<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was ausgegeben wird.
 *
 * Sieben Gegenstände, und jeder trägt seine Herkunft mit. Ein ausgegebener Wert ohne
 * Herkunft verliert sie endgültig: In einer Tabellenkalkulation gibt es keine Fußzeile, auf
 * die sich jemand berufen könnte.
 *
 * Heizaktivität und Verbrauch stehen getrennt und werden nie ineinander umgerechnet. Wer beides braucht, exportiert beides und stellt es selbst nebeneinander.
 */
enum ExportSubject: string
{
    case Measurements = 'messwerte';
    case Statistics = 'tageswerte';
    case HeatingIntervals = 'heizintervalle';
    case ControlHistory = 'steuerungshistorie';
    case Readings = 'ablesungen';
    case Costs = 'kosten';
    case Anomalies = 'hinweise';

    public function label(): string
    {
        return 'export.subject.'.$this->value;
    }

    /**
     * Ob dieser Gegenstand nach Raum oder Gerät eingeschränkt werden kann.
     */
    public function knowsRooms(): bool
    {
        return self::Costs !== $this;
    }

    /**
     * Ob dieser Gegenstand an einer Abrechnungsperiode hängt.
     */
    public function knowsPeriods(): bool
    {
        return self::Readings === $this || self::Costs === $this;
    }
}
