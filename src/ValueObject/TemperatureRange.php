<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Der Bereich, in dem sich ein Gerät verstellen lässt — so, wie es ihn selbst meldet.
 *
 * Ein Wert außerhalb wird abgelehnt, nicht gerundet. Wer 30 Grad an ein Thermostat
 * schickt, das bis 28 geht, hat sich vertan; stillschweigend 28 daraus zu machen, verbirgt
 * den Fehler und stellt etwas ein, das niemand wollte.
 *
 * Die Schrittweite gehört dazu. Ein Thermostat, das in halben Grad regelt, nimmt 21,3
 * nicht an — und was es nicht annimmt, soll die Anwendung gar nicht erst senden.
 */
final readonly class TemperatureRange
{
    /**
     * Was beim Rechnen mit Fließkommazahlen noch als „genau darauf" gilt: ein Tausendstel
     * Grad, weit unter jeder Schrittweite eines Thermostats.
     */
    private const float TOLERANCE = 0.001;

    public function __construct(
        public float $minimum,
        public float $maximum,
        public float $step,
    ) {
    }

    public function contains(float $value): bool
    {
        return $value >= $this->minimum - self::TOLERANCE && $value <= $this->maximum + self::TOLERANCE;
    }

    /**
     * Ob der Wert auf die Schrittweite fällt — gemessen ab dem kleinsten möglichen Wert.
     */
    public function matchesStep(float $value): bool
    {
        if ($this->step <= 0.0) {
            return true;
        }

        $steps = ($value - $this->minimum) / $this->step;

        return abs($steps - round($steps)) < self::TOLERANCE;
    }

    public function accepts(float $value): bool
    {
        return $this->contains($value) && $this->matchesStep($value);
    }
}
