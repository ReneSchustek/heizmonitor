<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\HealthLevel;

/**
 * Der Gesamtzustand für den Kopf der Startseite.
 *
 * Eine gestörte Verbindung ist eine Störung. Alles andere, was Aufmerksamkeit verlangt, ist ein
 * Hinweis, und zwar auch die stehende Abfrage: Die Kacheln sähen sonst weiter gut aus, und „in
 * Ordnung" wäre die eine Aussage, die dann sicher falsch ist.
 */
final readonly class DashboardHealth
{
    public function __construct(
        public HealthLevel $level,
        /** Wie viele Punkte offen sind: Störungen, Batterien, Auffälligkeiten, die stehende Abfrage. */
        public int $openPoints,
    ) {
    }

    public static function of(SystemState $state, int $openAnomalies): self
    {
        $points = \count($state->broken) + \count($state->batteries) + $openAnomalies + ($state->overdue ? 1 : 0);

        return new self(match (true) {
            [] !== $state->broken => HealthLevel::Fault,
            $points > 0 || !$state->isSetUp() => HealthLevel::Notice,
            default => HealthLevel::Fine,
        }, $points);
    }
}
