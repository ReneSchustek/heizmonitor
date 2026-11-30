<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Unit;

/**
 * Kosten, Abschläge und Saldo einer Einheit über alle Abrechnungsperioden.
 *
 * In Zeitrichtung, nicht in Eingaberichtung. Ein Verlauf liest sich von links nach
 * rechts wie die Jahre vergehen; die Übersichtsliste ordnet umgekehrt, und das ist dort
 * richtig.
 */
final readonly class CostTrend
{
    /**
     * @param list<CostTrendEntry> $entries chronologisch
     */
    public function __construct(
        public Unit $unit,
        public array $entries,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->entries;
    }

    /**
     * Ob mindestens eine Periode einen Preis je Einheit hergibt.
     */
    public function hasPrices(): bool
    {
        foreach ($this->entries as $entry) {
            if (null !== $entry->pricePerUnit()) {
                return true;
            }
        }

        return false;
    }
}
