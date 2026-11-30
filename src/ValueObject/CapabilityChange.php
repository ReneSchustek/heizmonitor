<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;
use App\Enum\Capability;

/**
 * Ein Gerät, das seit dem letzten Abgleich mehr oder weniger kann.
 *
 * Anders als eine Umbenennung wird das übernommen und nicht vorgeschlagen: Was ein Gerät
 * kann, bestimmt das Gerät. Ein Steuerbefehl an eine Fähigkeit, die es nach einem
 * Firmware-Wechsel nicht mehr hat, liefe ins Leere.
 */
final readonly class CapabilityChange
{
    /**
     * @param list<Capability> $added
     * @param list<Capability> $removed
     */
    public function __construct(
        public SmartHomeDevice $device,
        public array $added,
        public array $removed,
    ) {
    }
}
