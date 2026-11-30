<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Unit;

/**
 * Der Wasserverbrauch einer Einheit über die Abrechnungsperioden.
 *
 * Warm und kalt stehen als eigene Reihen nebeneinander. Sie zu addieren ergäbe zwar
 * Kubikmeter, aber keine Auskunft: Warmwasser trägt die Erwärmung mit und kostet ein
 * Vielfaches.
 *
 * Mit der Wärmeauswertung gibt es keine Verbindung. Wasser taucht in keiner
 * Wärmekennzahl auf, und keine Wärmekennzahl geht hier ein.
 */
final readonly class WaterOverview
{
    /**
     * @param list<WaterUsage> $hot  chronologisch
     * @param list<WaterUsage> $cold chronologisch
     */
    public function __construct(
        public Unit $unit,
        public array $hot,
        public array $cold,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->hot && [] === $this->cold;
    }

    public function latestHot(): ?WaterUsage
    {
        return $this->latestOf($this->hot);
    }

    public function previousHot(): ?WaterUsage
    {
        return $this->previousOf($this->hot);
    }

    public function latestCold(): ?WaterUsage
    {
        return $this->latestOf($this->cold);
    }

    public function previousCold(): ?WaterUsage
    {
        return $this->previousOf($this->cold);
    }

    /**
     * Die jüngste Periode einer Reihe.
     *
     * @param list<WaterUsage> $series
     */
    private function latestOf(array $series): ?WaterUsage
    {
        return [] === $series ? null : $series[\count($series) - 1];
    }

    /**
     * Die Periode davor — die Bezugsgröße der Veränderung.
     *
     * @param list<WaterUsage> $series
     */
    private function previousOf(array $series): ?WaterUsage
    {
        return \count($series) < 2 ? null : $series[\count($series) - 2];
    }

    /**
     * Ob irgendwo ein Zählerstand rückläufig ist.
     */
    public function hasDecliningReading(): bool
    {
        foreach ([...$this->hot, ...$this->cold] as $usage) {
            if ($usage->hasDecliningReading()) {
                return true;
            }
        }

        return false;
    }
}
