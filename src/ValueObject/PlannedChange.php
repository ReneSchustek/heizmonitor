<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;

/**
 * Was mit einem Gerät geschehen soll — so, wie es in der Vorschau steht.
 *
 * Der aktuelle Wert ist frisch gelesen und nicht aus der Messreihe genommen: Zwischen
 * der letzten Messung und dem Blick auf die Vorschau können Minuten liegen, in denen sich
 * etwas geändert hat.
 */
final readonly class PlannedChange
{
    public function __construct(
        public SmartHomeDevice $device,
        public float $current,
        public PlannedTarget $target,
    ) {
    }

    public function changes(): bool
    {
        return $this->target->changes($this->current);
    }
}
