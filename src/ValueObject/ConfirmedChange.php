<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;

/**
 * Ein Zielwert, den jemand bestätigt hat.
 *
 * Die Vorschau ist verbindlich. Gesendet wird, was dort stand — nicht, was eine zweite
 * Rechnung Sekunden später ergäbe. Zwischen Vorschau und Bestätigung kann sich der Wert am
 * Gerät geändert haben; dann bekommt der Benutzer trotzdem, was er gesehen und bestätigt
 * hat, und nicht etwas anderes.
 */
final readonly class ConfirmedChange
{
    public function __construct(
        public SmartHomeDevice $device,
        public float $celsius,
    ) {
    }
}
