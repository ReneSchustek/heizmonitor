<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Tag als Stützpunkt der Simulation: Sollwert, Heizgradtage, Heizdauer.
 *
 * Drei gemessene Größen und keine gerechnete. Der Sollwert stand am Gerät, die
 * Heizgradtage kommen aus der Wetterreihe, die Heizdauer aus den erkannten Intervallen.
 * Nichts davon ist ein Verbrauch, und aus nichts davon wird einer.
 *
 * Ein Tag ohne Heizgradtage taugt nicht als Stützpunkt. An einem Tag über der
 * Heizgrenze sagt die Heizdauer nichts über den Zusammenhang aus, den die Simulation sucht.
 */
final readonly class SimulationPoint
{
    public function __construct(
        public \DateTimeImmutable $day,
        public float $target,
        public float $degreeDays,
        public int $seconds,
    ) {
    }

    /**
     * Heizminuten je Heizgradtag — die Größe, über die verglichen wird.
     *
     * Sie macht kalte und milde Tage vergleichbar: Ohne diesen Bezug wäre jeder Winter eine
     * eigene Welt, und aus zwei Wintern ließe sich nichts lernen.
     */
    public function minutesPerDegreeDay(): float
    {
        // Ein Tag über der Heizgrenze hat keine solche Größe. Eine Null oder ein Unendlich an
        // ihrer Stelle ginge als Stützpunkt in die Kurve ein.
        if (!$this->isUsable()) {
            throw new \LogicException('Ein Tag ohne Heizgradtage oder Heizdauer ist kein Stützpunkt.');
        }

        return $this->seconds / 60 / $this->degreeDays;
    }

    /**
     * Ob dieser Tag als Stützpunkt taugt.
     */
    public function isUsable(): bool
    {
        return $this->degreeDays > 0.0 && $this->seconds > 0;
    }
}
