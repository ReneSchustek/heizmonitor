<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\Webhook;
use App\Enum\WebhookEvent;
use App\Message\DeliverWebhooks;
use App\MessageHandler\DeliverWebhooksHandler;
use App\Repository\WebhookRepository;
use App\Service\WebhookDispatcher;
use App\Service\WebhookSender;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Der Lauf, der die fällige Zustellungsschlange abarbeitet.
 *
 * Gemeldet wird nur ein Lauf, der etwas getan hat. Ein Eintrag je Minute ergäbe ein
 * Protokoll, in dem nichts steht — und in dem deshalb niemand nachsieht.
 *
 * Teilfehler als Teilfehler. Eine pauschale Erfolgsmeldung über einen Lauf mit einem
 * Fehlschlag wäre eine Unwahrheit.
 */
final class DeliverWebhooksHandlerTest extends KernelTestCase
{
    use CreatesStructure;

    public function testARunWithoutWorkSaysNothing(): void
    {
        self::bootKernel();
        $logger = new RecordingLogger();

        (new DeliverWebhooksHandler($this->service(WebhookSender::class), $logger))(new DeliverWebhooks());

        self::assertSame([], $logger->entries());
    }

    public function testAFailureIsReportedAsAFailure(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $webhook = new Webhook($property, 'Ziel', 'https://127.0.0.1:9/ereignis', $this->now());
        $webhook->setEvents([WebhookEvent::AnomalyDetected]);
        $this->service(WebhookRepository::class)->save($webhook);
        $this->service(WebhookDispatcher::class)->publishTo($webhook, WebhookEvent::AnomalyDetected, ['kind' => 'battery_low']);

        $logger = new RecordingLogger();
        (new DeliverWebhooksHandler($this->service(WebhookSender::class), $logger))(new DeliverWebhooks());

        self::assertStringContainsString('Zustellungslauf', $logger->everythingWritten());
        self::assertStringContainsString('"failed":1', $logger->everythingWritten());
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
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
