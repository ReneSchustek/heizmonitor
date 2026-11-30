<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, einen Steuerbefehl auszuführen.
 *
 * Die Nachricht trägt nur die Kennung. Alles andere steht in der Datenbank und ist dort zum
 * Zeitpunkt der Ausführung aktuell. In der Nachricht wäre es der Stand von vorhin, und bei
 * einem Steuerbefehl kommt es auf den heutigen an.
 */
final readonly class ExecuteControlCommand
{
    public function __construct(
        public int $commandId,
    ) {
    }
}
