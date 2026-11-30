<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, fällige Auszeiten zu beginnen, zu beenden und nachzufassen.
 *
 * Die Nachricht trägt nichts: Was fällig ist, steht in der Datenbank und ist dort zum
 * Zeitpunkt der Verarbeitung aktuell. Ein Neustart verliert damit keine geplante
 * Wiederherstellung.
 */
final readonly class RunOverrides
{
}
