<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Entity\SmartHomeConnection;
use App\Enum\ConnectionState;
use App\Enum\FindingSeverity;
use App\Repository\SmartHomeConnectionRepository;
use App\ValueObject\OperationReading;

/**
 * Wie es um die Anlagen steht: Zustand, letzte erfolgreiche Abfrage, Fehlschläge in Folge.
 *
 * Gezählt wird über alle Objekte. Diese Übersicht ist die des Betreibers und nicht die
 * eines Objekts; eine gestörte Anlage in der Ferienwohnung ist dieselbe Störung.
 *
 * Eine abgeschaltete Verbindung ist keine Störung. Wer sie abgeschaltet hat, wollte das
 * — sie steht in der Zählung, aber nicht in der Bewertung.
 */
final readonly class ConnectionsCheck implements OperationCheck
{
    public function __construct(
        private SmartHomeConnectionRepository $connections,
    ) {
    }

    public function key(): string
    {
        return 'connections';
    }

    public function position(): int
    {
        return 20;
    }

    public function inspect(): OperationReading
    {
        $active = array_values(array_filter(
            $this->connections->findAll(),
            static fn (SmartHomeConnection $connection): bool => $connection->isActive(),
        ));

        $failing = array_values(array_filter(
            $active,
            static fn (SmartHomeConnection $connection): bool => ConnectionState::Error === $connection->getState(),
        ));

        return new OperationReading(
            $this->key(),
            $this->severityOf($active, $failing),
            \sprintf('%d/%d', \count($active) - \count($failing), \count($active)),
            [
                'operations.connections.last_success' => $this->lastSuccess($active),
                'operations.connections.failures' => (string) $this->failures($active),
            ],
            [] === $failing ? null : 'operations.connections.failing',
        );
    }

    /**
     * @param list<SmartHomeConnection> $active
     * @param list<SmartHomeConnection> $failing
     */
    private function severityOf(array $active, array $failing): FindingSeverity
    {
        if ([] === $active) {
            // Keine Anlage ist kein Fehler: Eine frische Installation hat noch keine.
            return FindingSeverity::Info;
        }

        if (\count($failing) === \count($active)) {
            return FindingSeverity::Critical;
        }

        return [] === $failing ? FindingSeverity::Normal : FindingSeverity::Remarkable;
    }

    /**
     * @param list<SmartHomeConnection> $connections
     */
    private function lastSuccess(array $connections): string
    {
        $moments = array_values(array_filter(array_map(
            static fn (SmartHomeConnection $connection): ?\DateTimeImmutable => $connection->getLastSuccessAt(),
            $connections,
        )));

        return [] === $moments ? '—' : max($moments)->format('d.m.Y H:i');
    }

    /**
     * @param list<SmartHomeConnection> $connections
     */
    private function failures(array $connections): int
    {
        return array_sum(array_map(
            static fn (SmartHomeConnection $connection): int => $connection->getConsecutiveFailures(),
            $connections,
        ));
    }
}
