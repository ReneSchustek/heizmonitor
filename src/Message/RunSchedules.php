<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, fällige Umschaltpunkte auszuführen.
 *
 * Er trägt nichts: Was fällig ist, steht in der Datenbank und ist dort zum Zeitpunkt der
 * Verarbeitung aktuell.
 */
final readonly class RunSchedules
{
}
