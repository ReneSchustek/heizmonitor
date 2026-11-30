<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\Property;
use App\Enum\NotificationChannelKind;
use App\Enum\NotificationState;
use App\Integration\Fake\FakeNotificationProvider;
use App\Message\DispatchNotifications;
use App\Message\PlanNotifications;
use App\MessageHandler\DispatchNotificationsHandler;
use App\MessageHandler\PlanNotificationsHandler;
use App\Repository\NotificationChannelRepository;
use App\Repository\NotificationRepository;
use App\Service\NotificationChannelSecrets;
use App\Service\NotificationDispatcher;
use App\Service\NotificationSender;
use App\Service\SettingService;
use App\Tests\Support\CountingLockStore;
use App\Tests\Support\CreatesStructure;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Der Versandlauf.
 *
 * Ein Ausfall eines Wegs beeinträchtigt die übrigen nicht. Sonst hielte ein nicht
 * erreichbarer Server die ganze Schlange auf.
 *
 * Wiederholt wird nur, wo es Aussicht hat. Ein abgelehnter Schlüssel wird beim zweiten
 * Versuch nicht angenommen; ihn zwanzigmal zu schicken sperrt nur das Konto.
 *
 * Endgültig gescheitert heißt sichtbar, nicht verloren.
 */
final class NotificationDispatcherTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    public function testADueMessageGoesOut(): void
    {
        $channel = $this->prepare();
        $this->queue($channel, 'Erste');

        $result = $this->dispatcher()->dispatch();

        self::assertSame(1, $result->sent);
        self::assertTrue($result->isComplete());
        self::assertSame(NotificationState::Sent, $this->only()->getState());
        self::assertCount(1, $this->fake()->sent());
        self::assertSame('Erste', $this->fake()->sent()[0]->subject);
    }

    public function testTheLockIsRenewedForEveryMessage(): void
    {
        $channel = $this->prepare();
        $this->queue($channel, 'Erste');
        $this->queue($channel, 'Zweite');
        $store = new CountingLockStore();

        $dispatcher = new NotificationDispatcher(
            $this->notifications(),
            $this->sender(),
            $this->service(SettingService::class),
            $this->service(ClockInterface::class),
            new LockFactory($store),
        );

        self::assertSame(2, $dispatcher->dispatch()->sent);
        // Einmal beim Erwerben, danach je Eintrag; ohne die Verlängerung im Lauf stünde hier 1.
        self::assertSame(3, $store->renewals);
    }

    public function testADeferredMessageStaysInTheQueue(): void
    {
        $channel = $this->prepare();
        $notification = $this->queue($channel, 'Später');
        $notification->deferTo($this->now()->modify('+2 hours'));
        $this->notifications()->save($notification);

        $result = $this->dispatcher()->dispatch();

        self::assertSame(0, $result->total());
        self::assertSame(NotificationState::Pending, $this->only()->getState());
        self::assertSame([], $this->fake()->sent());
    }

    public function testASentMessageIsNotSentTwice(): void
    {
        $channel = $this->prepare();
        $this->queue($channel, 'Einmal');

        $this->dispatcher()->dispatch();
        $this->dispatcher()->dispatch();

        self::assertCount(1, $this->fake()->sent());
    }

    public function testARetryableFailureIsTriedAgainLater(): void
    {
        $channel = $this->prepare();
        $this->queue($channel, 'Gescheitert');
        $this->fake()->failWith(retryable: true);

        $result = $this->dispatcher()->dispatch();

        self::assertSame(1, $result->failed);
        self::assertFalse($result->isComplete());

        $found = $this->only();
        self::assertSame(NotificationState::Pending, $found->getState());
        self::assertSame(1, $found->getAttempts());
        // Mit Abstand: Ein gestörter Server wird nicht zusätzlich bedrängt.
        self::assertGreaterThan($this->now(), $found->getEarliestAt());
    }

    public function testARefusedKeyIsNotTriedAgain(): void
    {
        $channel = $this->prepare();
        $this->queue($channel, 'Abgelehnt');
        $this->fake()->failWith(retryable: false);

        $this->dispatcher()->dispatch();

        $found = $this->only();
        self::assertSame(NotificationState::Failed, $found->getState());
        self::assertFalse($found->getState()->isOpen());
    }

    public function testAFailedMessageStaysVisibleAndCanBeSentAgain(): void
    {
        $channel = $this->prepare();
        $this->queue($channel, 'Wieder');
        $this->fake()->failWith(retryable: false);
        $this->dispatcher()->dispatch();

        $found = $this->only();
        $found->retry($this->now());
        $this->notifications()->save($found);
        $this->fake()->succeed();

        self::assertSame(1, $this->dispatcher()->dispatch()->sent);
        self::assertSame(NotificationState::Sent, $this->only()->getState());
    }

    public function testTheFailureOfOneChannelDoesNotStopTheOthers(): void
    {
        $working = $this->prepare();
        $broken = new NotificationChannel($this->property, 'Kaputt', NotificationChannelKind::Gotify);
        $broken->setEndpoint('http://gotify.invalid');
        $this->channels()->save($broken);

        $this->queue($broken, 'Über den kaputten Weg');
        $this->queue($working, 'Über den heilen Weg');

        // Die Attrappe übernimmt nur den einen Weg; der andere läuft in den echten Anbieter
        // und scheitert an einem Namen, den es nicht gibt.
        $result = $this->dispatcher()->dispatch();

        self::assertSame(1, $result->sent);
        self::assertSame(1, $result->failed);
        self::assertCount(1, $this->fake()->sent());
    }

    public function testAFailedChannelSaysSoAtTheChannel(): void
    {
        $channel = $this->prepare();
        $this->fake()->failWith();

        $check = $this->sender()->send($channel, 'Test', 'Text');

        self::assertFalse($check->successful);
        self::assertTrue($check->retryable);
        self::assertTrue($channel->isTroubled());
        self::assertNotNull($channel->getLastError());
    }

    public function testTheSecretReachesTheProviderButNotTheChannelListing(): void
    {
        $channel = $this->prepare();
        $channel->setSecret('sehr-geheim');
        $this->service(NotificationChannelSecrets::class)->save($channel);

        $this->sender()->send($channel, 'Test', 'Text');

        // Entschlüsselt genau einmal, für den Versand — abgelegt bleibt er verschlüsselt.
        self::assertSame('sehr-geheim', $this->fake()->sent()[0]->secret);
        self::assertNotSame('sehr-geheim', $channel->getEncryptedSecret());
        self::assertTrue($channel->hasSecret());
    }

    public function testTheScheduledRunsPlanAndDispatch(): void
    {
        $channel = $this->prepare();
        $this->queue($channel, 'Aus dem Takt');

        // Der Planungslauf schreibt hier nichts — es gibt keine Regel; der Versandlauf
        // arbeitet die Schlange trotzdem ab.
        $this->service(PlanNotificationsHandler::class)(new PlanNotifications());
        $this->service(DispatchNotificationsHandler::class)(new DispatchNotifications());

        self::assertSame(NotificationState::Sent, $this->only()->getState());
    }

    public function testAWayWithoutAnImplementationIsReportedAndNotRetried(): void
    {
        $this->property = $this->createProperty('Haus');
        $channel = new NotificationChannel($this->property, 'Unbekannt', NotificationChannelKind::Webhook);
        $channel->setEndpoint('https://haus.example/hook');
        $this->channels()->save($channel);

        $sender = new NotificationSender(
            [],
            $this->service(NotificationChannelSecrets::class),
            $this->service(ClockInterface::class),
            new NullLogger(),
        );

        $check = $sender->send($channel, 'Test', 'Text');

        // Ein Weg, den niemand bedient, wird nicht wiederholt — er wird eingerichtet.
        self::assertFalse($check->successful);
        self::assertFalse($check->retryable);
    }

    /**
     * Ein Objekt mit einem Weg, den die Attrappe übernimmt.
     */
    private function prepare(): NotificationChannel
    {
        $this->property = $this->createProperty('Haus');

        $channel = new NotificationChannel($this->property, 'Postfach', NotificationChannelKind::Mail);
        $channel->setRecipient('wer@example.org');
        $this->channels()->save($channel);

        $this->fake()->reset();
        $this->fake()->handle(NotificationChannelKind::Mail->value);

        return $channel;
    }

    private function queue(NotificationChannel $channel, string $subject): Notification
    {
        $notification = new Notification(
            $this->property,
            $channel,
            $subject,
            'Ein Text ohne Zugangsdaten.',
            hash('sha256', $subject),
            $this->now(),
        );
        $this->notifications()->save($notification);

        return $notification;
    }

    private function only(): Notification
    {
        $found = $this->notifications()->findForProperty($this->property, null);
        self::assertCount(1, $found);

        return $found[0];
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function fake(): FakeNotificationProvider
    {
        return $this->service(FakeNotificationProvider::class);
    }

    private function dispatcher(): NotificationDispatcher
    {
        return $this->service(NotificationDispatcher::class);
    }

    private function sender(): NotificationSender
    {
        return $this->service(NotificationSender::class);
    }

    private function notifications(): NotificationRepository
    {
        return $this->service(NotificationRepository::class);
    }

    private function channels(): NotificationChannelRepository
    {
        return $this->service(NotificationChannelRepository::class);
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
