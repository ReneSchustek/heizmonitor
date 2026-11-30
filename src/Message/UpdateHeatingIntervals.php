<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, die Heizintervalle der Geräte einer Verbindung fortzuschreiben.
 *
 * Nach der Abfrage und nicht in ihr. Die Abfrage schreibt Messwerte; daraus Zeiträume
 * zu bilden ist eine eigene Arbeit, die scheitern darf, ohne die Messreihe zu gefährden.
 */
final readonly class UpdateHeatingIntervals
{
    public function __construct(
        public int $connectionId,
    ) {
    }
}
