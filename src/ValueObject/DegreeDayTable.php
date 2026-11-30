<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\Unit;

/**
 * Verbrauch und Heizgradtage einer Einheit über die Abrechnungsperioden.
 *
 * Die Grenzwerte stehen an der Tabelle. Zwei Zahlen aus verschiedenen Heizgrenzen sind
 * nicht vergleichbar; wer die Einstellung ändert, muss an der Auswertung sehen, womit sie
 * gerechnet wurde.
 *
 * Ohne Wetterquelle bleibt sie leer. Kein Ersatzwert, keine Vorgabe-Außentemperatur und
 * keine Herleitung aus Innentemperaturen.
 */
final readonly class DegreeDayTable
{
    /**
     * @param list<BillingPeriod> $periods in Zeitrichtung
     * @param list<DegreeDayRow>  $rows    die Räume in ihrer selbst gewählten Reihenfolge
     */
    public function __construct(
        public Unit $unit,
        public array $periods,
        public array $rows,
        public DegreeDayRow $total,
        public float $heatingLimit,
        public float $reference,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->periods;
    }

    /**
     * Ob überhaupt Wetterdaten vorliegen.
     */
    public function hasWeather(): bool
    {
        foreach ($this->total->cells as $cell) {
            if ($cell->hasWeather()) {
                return true;
            }
        }

        return false;
    }
}
