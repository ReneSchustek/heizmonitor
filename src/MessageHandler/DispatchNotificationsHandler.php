<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\DispatchNotifications;
use App\Service\NotificationDispatcher;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Arbeitet die fällige Warteschlange ab.
 *
 * Gemeldet wird nur ein Lauf, der etwas getan hat. Ein Eintrag je Minute ergäbe ein
 * Protokoll, in dem nichts steht.
 */
#[AsMessageHandler]
#[WithMonologChannel('notification')]
final readonly class DispatchNotificationsHandler
{
    public function __construct(
        private NotificationDispatcher $dispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DispatchNotifications $message): void
    {
        $result = $this->dispatcher->dispatch();

        if ($result->total() > 0) {
            // Teilfehler als Teilfehler: Eine pauschale Erfolgsmeldung über einen Lauf mit
            // einem Fehlschlag wäre eine Unwahrheit.
            $this->logger->info('Versandlauf: {sent} zugestellt, {failed} fehlgeschlagen.', [
                'sent' => $result->sent,
                'failed' => $result->failed,
            ]);
        }
    }
}
