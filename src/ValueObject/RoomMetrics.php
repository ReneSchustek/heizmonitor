<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Enum\MetricSource;

/**
 * Die Kennzahlen eines Raums über einen Zeitraum.
 *
 * Die Abdeckung gehört zur Zahl. Ein Monatsmittel aus vier Tagen ist kein
 * Monatsmittel — und ohne die Abdeckung daneben sieht man den Unterschied nie. Deshalb
 * führt jede Auswertung mit, aus wie vielen Messpunkten und aus wie vielen Tagen sie
 * entstanden ist.
 *
 * Lücken werden benannt, nicht gefüllt. Fehlen Tage, sinkt die Abdeckung; es wird
 * nichts fortgeschrieben und nichts interpoliert.
 */
final readonly class RoomMetrics
{
    /**
     * Ab dieser Abdeckung gilt ein Zeitraum als brauchbar belegt. Achtzig Prozent ist auch die
     * Vorgabe von `comparison.minimum_coverage`.
     */
    private const float WELL_COVERED = 0.8;

    public function __construct(
        public Room $room,
        public AnalysisPeriod $period,
        public MetricSource $source,
        public int $samples = 0,
        /** Tage mit Werten. */
        public int $days = 0,
        public ?float $temperatureAverage = null,
        public ?float $temperatureMinimum = null,
        public ?float $temperatureMaximum = null,
        public ?float $temperatureMedian = null,
        public ?float $targetAverage = null,
        public int $minutesAboveTarget = 0,
        public int $minutesBelowTarget = 0,
        public int $heatingSeconds = 0,
    ) {
    }

    public function isEmpty(): bool
    {
        return 0 === $this->samples;
    }

    /**
     * Wie viel des Zeitraums durch Tage mit Werten belegt ist, zwischen 0 und 1.
     */
    public function coverage(): float
    {
        return min(1.0, $this->days / $this->period->days());
    }

    public function isWellCovered(): bool
    {
        return $this->coverage() >= self::WELL_COVERED;
    }

    /**
     * Die mittlere Abweichung von Ist zu Soll: die Differenz der beiden Mittel.
     *
     * Negativ heißt kühler als eingestellt. Fehlt eines von beiden, gibt es keine
     * Abweichung — und keine Null, die eine behauptete.
     */
    public function deviation(): ?float
    {
        return null === $this->temperatureAverage || null === $this->targetAverage
            ? null
            : $this->temperatureAverage - $this->targetAverage;
    }
}
