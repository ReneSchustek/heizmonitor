<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Der Zusammenhang zwischen Sollwert und Heizdauer, aus den eigenen Daten eines Raums.
 *
 * Eine Gerade durch gemessene Punkte, keine Formel aus einem Buch. Wie viele Heizminuten
 * je Heizgradtag hat dieser Raum bei welchem Sollwert gebraucht? Die Steigung sagt, was ein
 * Grad ausmacht — in diesem Raum, in diesem Haus, bei dieser Nutzung.
 *
 * Ohne Streuung keine Aussage. Wer immer 21 Grad eingestellt hatte, liefert keine
 * Grundlage für die Schätzung von 20 Grad. Eine Faustformel an dieser Stelle wäre eine
 * Erfindung mit dem Anschein einer Messung.
 *
 * Die Bandbreite gehört zum Ergebnis. Eine Zahl ohne Streuung sähe aus wie eine Zusage.
 */
final readonly class SimulationModel
{
    /**
     * @param list<SimulationPoint> $points    die Tage, die eingegangen sind
     * @param float                 $slope     Änderung der Heizminuten je Heizgradtag je Kelvin
     * @param float                 $intercept Heizminuten je Heizgradtag bei null Grad Sollwert
     * @param float                 $spread    Abstand zwischen kleinstem und größtem Sollwert
     * @param float                 $deviation mittlerer Abstand der Punkte von der Geraden
     * @param ?string               $refusal   Übersetzungsschlüssel, warum keine Aussage möglich ist
     */
    private function __construct(
        public array $points,
        public float $slope = 0.0,
        public float $intercept = 0.0,
        public float $spread = 0.0,
        public float $deviation = 0.0,
        public ?string $refusal = null,
    ) {
    }

    /**
     * @param list<SimulationPoint> $points
     */
    public static function of(array $points, float $slope, float $intercept, float $spread, float $deviation): self
    {
        return new self($points, $slope, $intercept, $spread, $deviation);
    }

    /**
     * @param list<SimulationPoint> $points die Punkte, die es gab — für die Erklärung
     */
    public static function refused(string $reason, array $points = []): self
    {
        return new self($points, refusal: $reason);
    }

    public function isAvailable(): bool
    {
        return null === $this->refusal;
    }

    /**
     * Wie viele Tage eingegangen sind.
     */
    public function count(): int
    {
        return \count($this->points);
    }

    /**
     * Die erwarteten Heizminuten je Heizgradtag bei diesem Sollwert.
     *
     * Nie unter null. Eine negative Heizdauer gibt es nicht; wo die Gerade darunter
     * liefe, heißt das schlicht: bei diesem Sollwert wird nicht mehr geheizt.
     */
    public function minutesPerDegreeDayAt(float $target): float
    {
        return max(0.0, $this->intercept + $this->slope * $target);
    }

    /**
     * Die geschätzte Heizdauer über einen Zeitraum mit dieser Zahl von Heizgradtagen.
     *
     * Die Bandbreite folgt der Streuung der eigenen Punkte: Wo die Tage weit um die Gerade
     * streuen, ist die Aussage breiter — und das soll man sehen.
     */
    public function estimateFor(float $target, float $degreeDays): SimulationEstimate
    {
        return new SimulationEstimate(
            $this->minutesPerDegreeDayAt($target) * $degreeDays / 60,
            $this->deviation * $degreeDays / 60,
        );
    }

    /**
     * Der kleinste beobachtete Sollwert — mit dem größten die Grenze, innerhalb derer die
     * Aussage auf eigenen Messungen beruht.
     */
    public function lowestTarget(): float
    {
        return min($this->targets());
    }

    public function highestTarget(): float
    {
        return max($this->targets());
    }

    /**
     * Ob dieser Sollwert innerhalb der beobachteten Spanne liegt.
     *
     * Außerhalb wird fortgeschrieben, nicht mehr belegt. Zwischen 20 und 22 Grad
     * gemessen zu haben sagt wenig über 16 Grad; die Gerade liefert dort trotzdem eine Zahl,
     * und der Unterschied gehört an die Anzeige.
     */
    public function covers(float $target): bool
    {
        return $target >= $this->lowestTarget() && $target <= $this->highestTarget();
    }

    /**
     * @return non-empty-list<float>
     */
    private function targets(): array
    {
        $targets = array_map(static fn (SimulationPoint $point): float => $point->target, $this->points);

        return [] === $targets ? [0.0] : $targets;
    }
}
