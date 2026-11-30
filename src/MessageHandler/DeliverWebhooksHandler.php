<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\DeliverWebhooks;
use App\Service\WebhookSender;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Arbeitet die fällige Zustellungsschlange ab.
 *
 * Gemeldet wird nur ein Lauf, der etwas getan hat. Ein Eintrag je Minute ergäbe ein
 * Protokoll, in dem nichts steht.
 */
#[AsMessageHandler]
#[WithMonologChannel('notification')]
final readonly class DeliverWebhooksHandler
{
    public function __construct(
        private WebhookSender $sender,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeliverWebhooks $message): void
    {
        $result = $this->sender->dispatch();

        if ($result->total() > 0) {
            // Teilfehler als Teilfehler: Eine pauschale Erfolgsmeldung über einen Lauf mit
            // einem Fehlschlag wäre eine Unwahrheit.
            $this->logger->info('Zustellungslauf: {delivered} zugestellt, {failed} fehlgeschlagen.', [
                'delivered' => $result->sent,
                'failed' => $result->failed,
            ]);
        }
    }
}
