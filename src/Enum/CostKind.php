<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie sich eine Kostenart verhält.
 *
 * Grundkosten fallen an, ohne dass jemand heizt — Miete für die Erfassungsgeräte,
 * Grundpreis der Nahwärme, Wartung. Verbrauchskosten hängen an der abgelesenen Menge.
 * Die Unterscheidung entscheidet später darüber, was sich mit dem eigenen Messwert
 * überhaupt vergleichen lässt: Ein Grundpreis tut es nicht.
 *
 * Die dritte Art ist offen: Nicht jede Position einer Heizkostenabrechnung fällt in
 * eines der beiden Fächer, und sie in eines zu zwingen wäre eine Behauptung.
 */
enum CostKind: string
{
    case Base = 'base';
    case Consumption = 'consumption';
    case Other = 'other';

    public function label(): string
    {
        return 'billing.cost_kind.'.$this->value;
    }
}
