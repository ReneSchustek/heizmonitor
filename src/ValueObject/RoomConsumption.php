<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\MeterReading;
use App\Entity\Room;
use App\Enum\MeterKind;

/**
 * Was ein Raum in einer Periode verbraucht hat — über alle Geräte einer Art.
 *
 * Die Summe steht über der Kette, nicht über dem einzelnen Gerät. Wurde mitten in der
 * Periode getauscht, ist der Verbrauch des Raums die Summe beider Geräte. Wer nur das
 * aktuelle liest, sieht die halbe Wahrheit und schließt daraus auf einen Rückgang, den es
 * nicht gab.
 *
 * Eine Summe, in die ein Schätzwert eingegangen ist, ist eine geschätzte Summe. Das
 * Kennzeichen wandert mit; es an der Einzelablesung stehen zu lassen und in der Summe
 * fallen zu lassen wäre die stillere Art, es zu unterschlagen.
 *
 * Ohne Raumzuordnung ist der Raum leer, nicht der Verbrauch. Ein Erfassungsgerät, das
 * niemand einem Raum zugeordnet hat, zählt weiter — es erscheint gesammelt unter „ohne
 * Raumzuordnung" und fehlt nur in der Gegenüberstellung mit der eigenen Messung.
 */
final readonly class RoomConsumption
{
    /**
     * @param list<MeterReading> $readings die Ablesungen, aus denen die Summe entstanden ist
     */
    public function __construct(
        public ?Room $room,
        public MeterKind $kind,
        public Quantity $total,
        public array $readings,
    ) {
    }

    /**
     * Ob mindestens eine Ablesung dieser Summe geschätzt ist.
     */
    public function isEstimated(): bool
    {
        foreach ($this->readings as $reading) {
            if ($reading->isEstimated()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ob die Summe über mehr als ein Gerät geht — der Fall, in dem sie mehr sagt als eine
     * einzelne Ablesung.
     */
    public function spansSeveralDevices(): bool
    {
        return \count($this->readings) > 1;
    }

    public function isUnassigned(): bool
    {
        return !$this->room instanceof Room;
    }
}
