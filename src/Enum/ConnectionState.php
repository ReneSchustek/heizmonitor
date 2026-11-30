<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie es um eine Verbindung steht.
 *
 * `Error` ist kein Schönheitsfehler, sondern eine Bremse: Eine Verbindung in diesem
 * Zustand wird nicht weiter abgefragt, bis jemand sie geprüft hat. Ohne diese Bremse liefe
 * die Anwendung stundenlang gegen eine ausgeschaltete Box, füllte das Protokoll und
 * verdeckte damit die Fehler, auf die es ankommt.
 */
enum ConnectionState: string
{
    /** Noch nie erfolgreich verbunden. */
    case Untested = 'untested';

    /** Zuletzt erfolgreich verbunden. */
    case Ok = 'ok';

    /** Mehrfach hintereinander gescheitert — wird nicht weiter abgefragt. */
    case Error = 'error';

    public function label(): string
    {
        return 'connection.state.'.$this->value;
    }
}
