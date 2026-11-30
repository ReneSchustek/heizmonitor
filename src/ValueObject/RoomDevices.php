<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\MeterDevice;
use App\Entity\Room;

/**
 * Die Erfassungsgeräte eines Raums als Kette, mit dem, was an ihr nicht stimmt.
 *
 * Auch der Raum ohne Gerät steht hier. Ein Raum, für den die Abrechnung nichts führt,
 * ist eine Auskunft: Entweder hat er keinen Heizkörper, oder die Zuordnung fehlt noch. Ihn
 * aus der Liste zu nehmen ließe beides unbemerkt.
 */
final readonly class RoomDevices
{
    /**
     * @param list<MeterDevice> $devices nach Einbautag geordnet
     * @param list<ChainDefect>  $defects
     */
    public function __construct(
        public ?Room $room,
        public array $devices,
        public array $defects,
    ) {
    }

    public function isUnassigned(): bool
    {
        return !$this->room instanceof Room;
    }

    public function isEmpty(): bool
    {
        return [] === $this->devices;
    }

    public function hasDefects(): bool
    {
        return [] !== $this->defects;
    }
}
