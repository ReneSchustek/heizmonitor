<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;

/**
 * Ein Raum, verglichen mit seinem Vorzeitraum.
 *
 * Ungleiche Abdeckung ist kein Vergleich. Wer einen zu 100 Prozent belegten Zeitraum
 * gegen einen zu 30 Prozent belegten hält, vergleicht nichts — und bekommt trotzdem eine
 * Prozentzahl, die überzeugend aussieht. Deshalb steht die Warnung am Vergleich selbst.
 */
final readonly class RoomComparison
{
    /**
     * Ab diesem Unterschied in der Abdeckung ist der Vergleich nicht mehr tragfähig.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const float TOLERANCE = 0.2;

    public function __construct(
        public RoomMetrics $current,
        public ?RoomMetrics $previous = null,
    ) {
    }

    public function room(): Room
    {
        return $this->current->room;
    }

    public function temperature(): Change
    {
        return new Change($this->previous?->temperatureAverage, $this->current->temperatureAverage);
    }

    public function target(): Change
    {
        return new Change($this->previous?->targetAverage, $this->current->targetAverage);
    }

    public function heating(): Change
    {
        return new Change(
            null === $this->previous ? null : $this->previous->heatingSeconds / 3600,
            $this->current->heatingSeconds / 3600,
        );
    }

    /**
     * Ob die beiden Zeiträume unterschiedlich gut belegt sind.
     */
    public function coverageDiffers(): bool
    {
        return null !== $this->previous
            && abs($this->current->coverage() - $this->previous->coverage()) > self::TOLERANCE;
    }
}
