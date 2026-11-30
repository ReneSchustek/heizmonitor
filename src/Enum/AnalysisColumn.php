<?php

declare(strict_types=1);

namespace App\Enum;

use App\ValueObject\RoomComparison;

/**
 * Die Spalten der Auswertungstabelle — und wonach sie ordnen.
 *
 * Die Vergleichsregel steht an der Spalte, nicht in einer Verzweigung daneben. Die
 * Namen braucht es dreimal: als Liste erlaubter Werte, als Fälle der Sortierung und als
 * Schleife in der Vorlage. Stünden sie an allen dreien einzeln, müsste eine neue Spalte
 * überall nachgezogen werden; die vergessene Stelle wäre die, die still nach der
 * Zimmerreihenfolge sortiert.
 *
 * Absteigend bei allem, was eine Menge ist. Wer nach Heizdauer sortiert, sucht den Raum
 * mit der längsten. Das Zimmer dagegen ordnet aufsteigend nach seiner Position, der
 * Reihenfolge, in der jemand seine Zimmer im Kopf hat.
 */
enum AnalysisColumn: string
{
    case Room = 'zimmer';
    case Measured = 'ist';
    case Target = 'soll';
    case Deviation = 'abweichung';
    case Heating = 'heizdauer';
    case Coverage = 'abdeckung';

    public const self DEFAULT = self::Room;

    public function label(): string
    {
        return 'analysis.column.'.$this->value;
    }

    /**
     * In welche Richtung diese Spalte ordnet — für die Sprachausgabe.
     *
     * Das Zimmer und die Abweichung ordnen aufsteigend, die Spalten mit Mengen absteigend. Bei
     * der Abweichung steht der Raum oben, der am weitesten unter seinem Sollwert liegt.
     */
    public function direction(): string
    {
        return self::Room === $this || self::Deviation === $this ? 'ascending' : 'descending';
    }

    /**
     * Die Ordnung zweier Zeilen nach dieser Spalte.
     */
    public function compare(RoomComparison $left, RoomComparison $right): int
    {
        return match ($this) {
            // Ohne Wert ganz nach hinten (-273.0 liegt unter jeder Temperatur): Ein fehlender
            // Messwert ist keine kalte Wohnung.
            self::Measured => ($right->current->temperatureAverage ?? -273.0) <=> ($left->current->temperatureAverage ?? -273.0),
            self::Target => ($right->current->targetAverage ?? -273.0) <=> ($left->current->targetAverage ?? -273.0),
            // Ohne Wert ganz nach hinten; 0,0 täte, als läge der Raum genau auf dem Sollwert.
            self::Deviation => ($left->current->deviation() ?? \PHP_FLOAT_MAX) <=> ($right->current->deviation() ?? \PHP_FLOAT_MAX),
            self::Heating => $right->current->heatingSeconds <=> $left->current->heatingSeconds,
            self::Coverage => $right->current->coverage() <=> $left->current->coverage(),
            self::Room => $left->room()->getPosition() <=> $right->room()->getPosition(),
        };
    }
}
