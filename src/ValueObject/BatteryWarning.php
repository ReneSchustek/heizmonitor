<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;

/**
 * Ein Gerät, dessen Batterie zur Neige geht.
 *
 * Die Warnung steht auf der Startseite und nicht in der Geräteliste: Ein leeres Thermostat
 * meldet irgendwann gar nichts mehr, und dann sieht die Startseite plausibel aus, obwohl
 * ein Raum längst nicht mehr misst.
 */
final readonly class BatteryWarning
{
    public function __construct(
        public SmartHomeDevice $device,
        public int $percent,
    ) {
    }
}
