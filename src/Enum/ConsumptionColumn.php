<?php

declare(strict_types=1);

namespace App\Enum;

use App\ValueObject\ConsumptionRow;

/**
 * Die festen Spalten der Vergleichstabelle — und wonach sie ordnen.
 *
 * Die Periodenspalten stehen nicht hier. Wie viele es gibt, entscheidet der Bestand;
 * nach ihnen wird über die Kennung der Periode geordnet. Was hier steht, gilt unabhängig
 * davon, wie viele Abrechnungsjahre erfasst sind.
 *
 * Absteigend bei allem, was eine Menge ist. Wer nach der Veränderung sortiert, sucht
 * den auffälligsten Raum, und der steht dann oben. Das Zimmer dagegen ordnet aufsteigend
 * nach der eigenen Raumreihenfolge.
 */
enum ConsumptionColumn: string
{
    case Room = 'zimmer';
    case Latest = 'letzte';
    case Difference = 'differenz';
    case Percent = 'prozent';
    case Average = 'mittel';

    public const self DEFAULT = self::Room;

    public function label(): string
    {
        return 'consumption.column.'.$this->value;
    }

    public function direction(): string
    {
        return self::Room === $this ? 'ascending' : 'descending';
    }

    /**
     * Die Ordnung zweier Zeilen nach dieser Spalte.
     *
     * Zeilen ohne Wert stehen hinten: Ein Raum ohne Erfassungsgerät ist kein Raum ohne
     * Verbrauch, und oben in einer nach Menge sortierten Liste hätte er nichts verloren.
     */
    public function compare(ConsumptionRow $left, ConsumptionRow $right): int
    {
        return match ($this) {
            self::Room => self::byPosition($left, $right),
            self::Latest => self::descending($left->latest()?->total?->asNumber(), $right->latest()?->total?->asNumber()),
            self::Difference => self::descending($left->recent()->absolute(), $right->recent()->absolute()),
            self::Percent => self::descending($left->recent()->percent(), $right->recent()->percent()),
            self::Average => self::descending($left->average()?->asNumber(), $right->average()?->asNumber()),
        };
    }

    /**
     * Absteigend, mit den Zeilen ohne Wert am Ende.
     */
    private static function descending(?float $left, ?float $right): int
    {
        if (null === $left || null === $right) {
            return (null === $left ? 1 : 0) <=> (null === $right ? 1 : 0);
        }

        return $right <=> $left;
    }

    /**
     * Die selbst gewählte Raumreihenfolge, die Unzugeordneten zuletzt.
     */
    private static function byPosition(ConsumptionRow $left, ConsumptionRow $right): int
    {
        if ($left->isUnassigned() !== $right->isUnassigned()) {
            return $left->isUnassigned() ? 1 : -1;
        }

        return [$left->room?->getPosition(), $left->room?->getName()]
            <=> [$right->room?->getPosition(), $right->room?->getName()];
    }
}
