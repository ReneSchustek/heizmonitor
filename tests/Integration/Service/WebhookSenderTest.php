<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Property;
use App\Entity\Webhook;
use App\Entity\WebhookDelivery;
use App\Enum\WebhookDeliveryState;
use App\Enum\WebhookEvent;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookRepository;
use App\Service\SettingService;
use App\Service\WebhookDispatcher;
use App\Service\WebhookSecrets;
use App\Service\WebhookSender;
use App\Service\WebhookSignature;
use App\Tests\Support\CountingLockStore;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;

/**
 * Die Zustellung an ein Ereignisziel.
 *
 * Ein nicht erreichbares Ziel hält die übrigen nicht auf, und was nicht ankam,
 * verschwindet nicht: Es bleibt im Fehlerkorb stehen und lässt sich erneut verschicken.
 *
 * Ein dauerhaft nicht erreichbares Ziel wird abgeschaltet und das gemeldet. Ohne diese
 * Meldung verschwände es stillschweigend, und niemand wüsste, warum keine Ereignisse mehr
 * ankommen.
 */
final class WebhookSenderTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    public function testTheLockIsRenewedForEveryDelivery(): void
    {
        $webhook = $this->webhook();
        $this->publish($webhook);
        $this->publish($webhook);
        $store = new CountingLockStore();
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['http_code' => 200]));

        self::assertSame(2, $this->senderWith($client, null, new LockFactory($store))->dispatch()->sent);
        // Einmal beim Erwerben, danach je Eintrag; ohne die Verlängerung im Lauf stünde hier 1.
        self::assertSame(3, $store->renewals);
    }

    public function testASuccessfulDeliveryIsMarkedAndResetsTheFailures(): void
    {
        $webhook = $this->webhook();
        $this->publish($webhook);

        $result = $this->senderReturning(200)->dispatch();
        $delivery = $this->deliveries()->findForWebhook($webhook)[0];

        self::assertSame(1, $result->sent);
        self::assertTrue($result->isComplete());
        self::assertSame(WebhookDeliveryState::Delivered, $delivery->getState());
        self::assertSame(1, $delivery->getAttempts());
        self::assertNotNull($webhook->getLastSuccessAt());
        self::assertSame(0, $webhook->getConsecutiveFailures());
    }

    public function testTheCallCarriesTheSignatureAndTheEvent(): void
    {
        $webhook = $this->webhook();
        $this->service(WebhookSecrets::class)->save($webhook, 'geheim');
        $this->publish($webhook);

        $seen = null;
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen = $options;

            return new MockResponse('', ['http_code' => 200]);
        });

        $this->senderWith($client)->dispatch();

        self::assertIsArray($seen);
        $headers = implode("\n", $seen['headers']);
        self::assertStringContainsString(WebhookSignature::HEADER.': t=', $headers);
        self::assertStringContainsString(WebhookSignature::EVENT_HEADER.': anomaly.detected', $headers);
    }

    public function testTheBodyCarriesEventAndPayload(): void
    {
        $webhook = $this->webhook();
        $this->publish($webhook);

        $body = null;
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$body): MockResponse {
            $body = $options['body'];

            return new MockResponse('', ['http_code' => 200]);
        });

        $this->senderWith($client)->dispatch();
        $envelope = json_decode((string) $body, true, 8, \JSON_THROW_ON_ERROR);

        self::assertIsArray($envelope);
        self::assertSame('anomaly.detected', $envelope['event']);
        self::assertSame(['kind' => 'battery_low'], $envelope['data']);
        self::assertArrayHasKey('sentAt', $envelope);
    }

    public function testARefusedCallStaysInTheQueueForAnotherAttempt(): void
    {
        $webhook = $this->webhook();
        $this->publish($webhook);

        $result = $this->senderReturning(503)->dispatch();
        $delivery = $this->deliveries()->findForWebhook($webhook)[0];

        self::assertSame(1, $result->failed);
        self::assertFalse($result->isComplete());
        self::assertSame(WebhookDeliveryState::Pending, $delivery->getState());
        self::assertSame('status 503', $delivery->getLastError());
        // Der nächste Versuch wartet — ein gestörter Server wird nicht bedrängt.
        self::assertGreaterThan($delivery->getCreatedAt(), $delivery->getEarliestAt());
    }

    public function testAfterTheLastAttemptItLandsInTheBasketInsteadOfVanishing(): void
    {
        $this->settings()->set(WebhookSender::ATTEMPTS, '1', null);
        $webhook = $this->webhook();
        $this->publish($webhook);

        $this->senderReturning(500)->dispatch();
        $delivery = $this->deliveries()->findForWebhook($webhook)[0];

        self::assertSame(WebhookDeliveryState::Failed, $delivery->getState());
        self::assertSame(1, $delivery->getAttempts());
    }

    public function testAFailedDeliveryCanBeQueuedAgainByHand(): void
    {
        $this->settings()->set(WebhookSender::ATTEMPTS, '1', null);
        $webhook = $this->webhook();
        $this->publish($webhook);
        $this->senderReturning(500)->dispatch();

        $delivery = $this->deliveries()->findForWebhook($webhook)[0];
        $delivery->retry($this->now());
        $this->deliveries()->save($delivery);

        $result = $this->senderReturning(200)->dispatch();

        self::assertSame(1, $result->sent);
        self::assertSame(WebhookDeliveryState::Delivered, $this->deliveries()->findForWebhook($webhook)[0]->getState());
    }

    public function testAHopelessTargetIsDisabledAndReported(): void
    {
        $this->settings()->set(WebhookSender::ATTEMPTS, '1', null);
        $this->settings()->set(WebhookSender::FAILURE_LIMIT, '2', null);
        $webhook = $this->webhook();
        $logger = new RecordingLogger();

        foreach ([1, 2] as $ignored) {
            $this->publish($webhook);
            $this->senderReturning(500, $logger)->dispatch();
        }

        self::assertFalse($webhook->isActive());
        self::assertStringContainsString('abgeschaltet', $logger->everythingWritten());
    }

    public function testAnInactiveTargetGetsNothing(): void
    {
        $webhook = $this->webhook();
        $this->publish($webhook);
        $webhook->disable();
        $this->webhooks()->save($webhook);

        $result = $this->senderReturning(200)->dispatch();

        self::assertSame(0, $result->total());
    }

    public function testATargetThatIsNotReachableAtAllIsNoException(): void
    {
        $webhook = $this->webhook();
        $this->publish($webhook);

        $client = new MockHttpClient(static function (): MockResponse {
            return new MockResponse([], ['error' => 'Verbindung abgelehnt']);
        });

        $result = $this->senderWith($client)->dispatch();

        self::assertSame(1, $result->failed);
        self::assertSame('transport', $this->deliveries()->findForWebhook($webhook)[0]->getLastError());
    }

    public function testOnlySubscribedTargetsGetADelivery(): void
    {
        $listening = $this->webhook();
        $other = new Webhook($this->property, 'Anderes', 'https://example.org/anders', $this->now());
        $other->setEvents([WebhookEvent::DeviceOffline]);
        $this->webhooks()->save($other);

        $reached = $this->service(WebhookDispatcher::class)
            ->publish($this->property, WebhookEvent::AnomalyDetected, ['kind' => 'battery_low']);

        self::assertSame(1, $reached);
        self::assertCount(1, $this->deliveries()->findForWebhook($listening));
        self::assertCount(0, $this->deliveries()->findForWebhook($other));
    }

    private function publish(Webhook $webhook): WebhookDelivery
    {
        return $this->service(WebhookDispatcher::class)
            ->publishTo($webhook, WebhookEvent::AnomalyDetected, ['kind' => 'battery_low']);
    }

    private function webhook(): Webhook
    {
        self::bootKernel();
        $this->property = $this->createProperty('Haus');

        $webhook = new Webhook($this->property, 'Hausautomation', 'https://example.org/ereignis', $this->now());
        $webhook->setEvents([WebhookEvent::AnomalyDetected]);
        $this->webhooks()->save($webhook);

        return $webhook;
    }

    private function senderReturning(int $status, ?RecordingLogger $logger = null): WebhookSender
    {
        return $this->senderWith(new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['http_code' => $status])), $logger);
    }

    private function senderWith(
        MockHttpClient $client,
        ?RecordingLogger $logger = null,
        ?LockFactory $locks = null,
    ): WebhookSender {
        return new WebhookSender(
            $locks ?? $this->service(LockFactory::class),
            $client,
            $this->deliveries(),
            $this->webhooks(),
            $this->service(WebhookSecrets::class),
            new WebhookSignature(),
            $this->settings(),
            $this->service(ClockInterface::class),
            $logger ?? new RecordingLogger(),
            5,
        );
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function deliveries(): WebhookDeliveryRepository
    {
        return $this->service(WebhookDeliveryRepository::class);
    }

    private function webhooks(): WebhookRepository
    {
        return $this->service(WebhookRepository::class);
    }

    private function settings(): SettingService
    {
        return $this->service(SettingService::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
