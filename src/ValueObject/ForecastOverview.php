<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;

/**
 * Die Hochrechnung einer laufenden Abrechnungsperiode — die Wohnung und ihre Räume.
 *
 * Die Wohnung ist keine Summe der Räume. Sie wird aus der Summe der Zwischenstände und
 * der Summe der Vorjahre gerechnet; die Verfahren sehen dabei eine längere Reihe und
 * schätzen sich anders ein. Zwei Wege zum selben Ergebnis wären hier zufällig, nicht
 * garantiert — und die Anwendung behauptet das Gegenteil nicht.
 */
final readonly class ForecastOverview
{
    /**
     * @param list<ForecastRange> $rooms
     */
    public function __construct(
        public BillingPeriod $period,
        public ForecastRange $unit,
        public array $rooms,
        /** Ob eine Wetterquelle die witterungsabhängigen Verfahren speisen konnte. */
        public bool $hasWeather,
        public CostForecast $costs,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->unit->isEmpty() && [] === array_filter(
            $this->rooms,
            static fn (ForecastRange $range): bool => !$range->isEmpty(),
        );
    }
}
