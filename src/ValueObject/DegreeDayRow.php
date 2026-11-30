<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;

/**
 * Ein Raum über die Abrechnungsperioden, mit Verbrauch je Heizgradtag.
 *
 * Ohne Raum ist es die Summenzeile der ganzen Einheit.
 */
final readonly class DegreeDayRow
{
    /**
     * @param list<DegreeDayCell> $cells eine Zelle je Periode, in Zeitrichtung
     */
    public function __construct(
        public ?Room $room,
        public array $cells,
    ) {
    }
}
