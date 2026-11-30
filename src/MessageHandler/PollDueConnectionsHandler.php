<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PollConnection;
use App\Message\PollDueConnections;
use App\Repository\SmartHomeConnectionRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Sucht die fälligen Verbindungen und beauftragt je eine Abfrage.
 *
 * Er fragt selbst nichts ab. Ein Handler, der der Reihe nach zwanzig Anlagen befragt,
 * steht bei der ersten, die nicht antwortet, für sein ganzes Zeitlimit still. Ein Auftrag
 * je Verbindung verteilt das auf die Arbeiter.
 */
#[AsMessageHandler]
final readonly class PollDueConnectionsHandler
{
    public function __construct(
        private SmartHomeConnectionRepository $connections,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(PollDueConnections $message): void
    {
        $moment = $this->clock->now();

        foreach ($this->connections->findDue($moment) as $connection) {
            $this->bus->dispatch(new PollConnection((int) $connection->getId()));
        }
    }
}
