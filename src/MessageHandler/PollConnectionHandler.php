<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PollConnection;
use App\Message\UpdateHeatingIntervals;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ConnectionPoller;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Fragt genau eine Verbindung ab.
 *
 * Je Verbindung eine Nachricht: Eine Anlage, die nicht antwortet, hält die übrigen damit
 * nicht auf — sie belegt einen Arbeiter, und die anderen Nachrichten laufen weiter.
 */
#[AsMessageHandler]
#[WithMonologChannel('polling')]
final readonly class PollConnectionHandler
{
    public function __construct(
        private SmartHomeConnectionRepository $connections,
        private ConnectionPoller $poller,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(PollConnection $message): void
    {
        $connection = $this->connections->find($message->connectionId);

        if (null === $connection) {
            // Die Verbindung ist zwischen Auftrag und Verarbeitung entfernt worden. Das
            // ist kein Fehler — es gibt nur nichts mehr zu tun.
            return;
        }

        $result = $this->poller->poll($connection);

        $this->logger->info('Abfrage der Verbindung {connection}: {written} Werte von {devices} Geräten.', [
            'connection' => $connection->getName(),
            'devices' => $result->devices,
            'written' => $result->written,
            'problem' => $result->problem,
        ]);

        // Aus den frischen Werten werden Zeiträume — in eigener Nachricht. Ein Fehler
        // dabei darf die Messreihe nicht gefährden, die gerade erst geschrieben wurde.
        if ($result->written > 0) {
            $this->bus->dispatch(new UpdateHeatingIntervals((int) $connection->getId()));
        }
    }
}
