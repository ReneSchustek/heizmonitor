<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, eine Verbindung abzufragen.
 *
 * Die Nachricht trägt nur die Kennung. Alles andere steht in der Datenbank und ist dort
 * zum Zeitpunkt der Verarbeitung aktuell; in der Nachricht wäre es der Stand von vorhin.
 */
final readonly class PollConnection
{
    public function __construct(
        public int $connectionId,
    ) {
    }
}
