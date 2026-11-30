<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;

/**
 * Was gefragt wurde: welche Räume, welcher Sollwert statt welchem, über welchen Zeitraum.
 *
 * Nichts davon wird abgelegt. Eine Simulation ist keine Messung; ein gespeichertes
 * Ergebnis fände am nächsten Tag den Weg in eine Auswertung, und dort stünde eine Zahl, die
 * niemand gemessen hat, neben Zahlen, die gemessen wurden.
 *
 * Das Ende ist ausschließend, wie überall in dieser Anwendung: Ein Tag reicht von
 * Mitternacht bis Mitternacht des Folgetags.
 */
final readonly class SimulationRequest
{
    /**
     * @param list<Room> $rooms
     * @param ?float     $assumedMean angenommenes Außentemperaturmittel; `null` heißt „Vorjahr"
     */
    public function __construct(
        public array $rooms,
        public float $simulatedTarget,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        public ?float $assumedMean = null,
    ) {
    }

    /**
     * Wie viele Tage der Zeitraum umfasst — angefangene zählen mit.
     */
    public function days(): int
    {
        return CalendarDays::between($this->from, $this->until);
    }

    /**
     * Derselbe Zeitraum ein Jahr früher — die Vorgabe für die angenommene Außentemperatur.
     */
    public function lastYear(): self
    {
        return new self($this->rooms, $this->simulatedTarget, $this->from->modify('-1 year'), $this->until->modify('-1 year'));
    }
}
