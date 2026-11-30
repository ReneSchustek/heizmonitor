<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\HeatingSchedule;
use App\Entity\SmartHomeDevice;

/**
 * Ein bevorstehender Umschaltpunkt mit dem, was er wirklich bewirkt.
 *
 * Die betroffenen Geräte stehen dabei, nicht nur der Plan. Ein Plan für das ganze
 * Objekt, den an jedem einzelnen Gerät ein Raumplan schlägt, schaltet nirgends — und wer
 * nur den Plan sähe, erwartete trotzdem eine Umschaltung.
 */
final readonly class ForecastPoint
{
    /**
     * @param list<SmartHomeDevice> $devices Geräte, an denen dieser Plan der speziellste ist
     */
    public function __construct(
        public \DateTimeImmutable $moment,
        public float $celsius,
        public HeatingSchedule $schedule,
        public array $devices,
    ) {
    }

    /**
     * Ob dieser Punkt an keinem Gerät ankommt, weil überall ein speziellerer Plan gilt.
     */
    public function isOverruled(): bool
    {
        return [] === $this->devices;
    }
}
