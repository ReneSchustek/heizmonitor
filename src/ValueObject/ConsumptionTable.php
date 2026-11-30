<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;

/**
 * Die Vergleichstabelle: Räume gegen Abrechnungsperioden.
 *
 * Das Leitbeispiel steht hier drin — ein Raum, dessen Verbrauch sich von
 * einem Jahr aufs nächste verdoppelt, ohne dass sich am Heizen etwas geändert hätte. Die
 * Darstellung ist deshalb einfach; die Sorgfalt steckt in dem, was daneben steht.
 *
 * Ungleich lange Perioden sind kein Vergleich. Überschreitet die Abweichung die
 * eingestellte Schwelle, sagt die Tabelle das — und stellt die normierte Spalte neben
 * den Rohwert, nicht an seine Stelle.
 */
final readonly class ConsumptionTable
{
    /**
     * @param list<BillingPeriod>  $periods   chronologisch
     * @param list<ConsumptionRow> $rows      nach der gewählten Spalte geordnet
     * @param positive-int         $reference die Bezugsdauer der normierten Spalte in Tagen
     */
    public function __construct(
        public array $periods,
        public array $rows,
        public ConsumptionRow $total,
        public ConsumptionSort $sort,
        public bool $lengthsDiffer,
        public int $reference,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->periods || [] === $this->rows;
    }

    /**
     * Ob überhaupt eine Ablesung vorliegt. Perioden ohne jede Messung ergeben eine Tabelle
     * aus lauter leeren Zellen — die sagt etwas, aber nichts über Verbrauch.
     */
    public function hasValues(): bool
    {
        return $this->total->hasValues();
    }

    /**
     * Ob irgendwo ein Schätzwert eingegangen ist — für die Legende unter der Tabelle.
     */
    public function hasEstimates(): bool
    {
        foreach ($this->rows as $row) {
            if ($row->hasEstimate()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ob in irgendeiner Periode ein Gerätewechsel liegt.
     */
    public function hasDeviceChanges(): bool
    {
        foreach ($this->rows as $row) {
            foreach ($row->cells as $cell) {
                if ($cell->deviceChange) {
                    return true;
                }
            }
        }

        return false;
    }
}
