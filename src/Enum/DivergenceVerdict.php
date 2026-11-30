<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie weit eigene Messung und fremde Abrechnung auseinanderliegen.
 *
 * Ein Befund, keine Ursache. „Deutlich abweichend" heißt: Die beiden Veränderungsraten
 * unterscheiden sich stark. Es heißt nicht, dass jemand falsch gemessen oder falsch
 * abgerechnet hat. Diese Zurückhaltung macht den Bericht belastbar, denn eine erfundene
 * Behauptung wäre das Erste, was ein Abrechner angreift.
 *
 * Zu jedem Befund gehören die harmlosen Erklärungen. Sie stehen im Text daneben, nicht
 * im Kleingedruckten: Schätzwert, Gerätewechsel, geänderter Verteilerschlüssel, andere
 * Periodenlänge, unvollständige eigene Messung, geändertes Heizverhalten anderer Parteien.
 */
enum DivergenceVerdict: string
{
    case Unremarkable = 'unremarkable';
    case Noticeable = 'noticeable';
    case Pronounced = 'pronounced';

    public function label(): string
    {
        return 'divergence.verdict.'.$this->value;
    }

    /**
     * Der Satz, der zum Befund gehört — mit den möglichen harmlosen Erklärungen.
     */
    public function explanation(): string
    {
        return 'divergence.verdict.'.$this->value.'_text';
    }

    /**
     * Die Gestaltungsrolle. Auffällig ist ein Hinweis, deutlich abweichend eine Warnung —
     * und unauffällig bleibt unauffällig, statt ein grünes Häkchen zu bekommen: Der
     * Vergleich bestätigt nichts, er widerspricht nur nicht.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Unremarkable => 'notice',
            self::Noticeable => 'notice notice--warn',
            self::Pronounced => 'notice notice--error',
        };
    }
}
