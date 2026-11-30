<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\WeatherMeasurement;

/**
 * Das Wetter eines Zeitraums, zusammengefasst.
 *
 * Die Abdeckung gehört zur Zahl. Heizgradtage aus zweihundert von dreihundertfünfundsechzig
 * Tagen sehen aus wie eine Jahressumme und sind keine. Wer sie ohne die Abdeckung liest,
 * hält einen halben Winter für einen milden.
 *
 * Die Grenzwerte stehen dabei. Zwei Summen aus verschiedenen Heizgrenzen sind nicht
 * vergleichbar.
 */
final readonly class WeatherSummary
{
    /**
     * @param list<WeatherMeasurement> $days chronologisch
     */
    public function __construct(
        public array $days,
        /** Wie viele Tage der Zeitraum umfasst. */
        public int $expectedDays,
        public float $heatingLimit,
        public float $reference,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->days;
    }

    public function degreeDays(): float
    {
        return round(array_sum(array_map(
            static fn (WeatherMeasurement $day): float => $day->getDegreeDays(),
            $this->days,
        )), 2);
    }

    /**
     * Das Mittel der Tagesmittel — oder nichts, wenn kein Tag vorliegt.
     */
    public function meanTemperature(): ?float
    {
        if ([] === $this->days) {
            return null;
        }

        $sum = array_sum(array_map(static fn (WeatherMeasurement $day): float => $day->getMean(), $this->days));

        return round($sum / \count($this->days), 1);
    }

    public function coldestDay(): ?WeatherMeasurement
    {
        return $this->extreme(true);
    }

    public function warmestDay(): ?WeatherMeasurement
    {
        return $this->extreme(false);
    }

    /**
     * Der Anteil der erfassten Tage am Zeitraum, in Prozent.
     */
    public function coverage(): float
    {
        return $this->expectedDays < 1 ? 0.0 : round(\count($this->days) / $this->expectedDays * 100, 1);
    }

    /**
     * Ob die Reihe vollständig genug ist, um als Zeitraumsumme zu gelten.
     */
    public function isComplete(): bool
    {
        return \count($this->days) >= $this->expectedDays;
    }

    private function extreme(bool $coldest): ?WeatherMeasurement
    {
        $found = null;

        foreach ($this->days as $day) {
            if (!$found instanceof WeatherMeasurement
                || ($coldest ? $day->getMean() < $found->getMean() : $day->getMean() > $found->getMean())) {
                $found = $day;
            }
        }

        return $found;
    }
}
