<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\ScheduleEntry;

/**
 * Ein fälliger Umschaltpunkt: zu diesem Zeitpunkt auf diesen Sollwert.
 *
 * Der Zeitpunkt ist ausgerechnet, der Eintrag steht dabei: In der Vorschau soll stehen,
 * welche Zeile des Plans dahintersteckt.
 */
final readonly class SwitchPoint
{
    public function __construct(
        public \DateTimeImmutable $moment,
        public float $celsius,
        public ScheduleEntry $entry,
    ) {
    }
}
