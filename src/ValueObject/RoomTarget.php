<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Sollwert, wie ihn ein einzelnes Gerät führt.
 *
 * Der Gerätename gehört dazu. Zwei Thermostate in einem Raum mit 18 und 22 Grad ergeben
 * keinen Raum mit 20 Grad Soll, sondern einen Widerspruch — und der ist nur zu lösen, wenn
 * dabeisteht, welches Gerät welchen Wert hält.
 */
final readonly class RoomTarget
{
    public function __construct(
        public string $device,
        public float $value,
    ) {
    }
}
