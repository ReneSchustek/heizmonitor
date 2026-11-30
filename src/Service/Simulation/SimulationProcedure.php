<?php

declare(strict_types=1);

namespace App\Service\Simulation;

use App\ValueObject\SimulationModel;
use App\ValueObject\SimulationPoint;

/**
 * Das Verfahren hinter der Simulation: eine Ausgleichsgerade durch die eigenen Tage.
 *
 * Ohne Datenbank, damit es sich von Hand nachrechnen lässt. Hier hängt eine Zahl dran,
 * die jemand seiner Familie als „ein Grad weniger spart uns dreißig Stunden Heizen"
 * weitererzählt. Wer sie nicht auf einem Blatt Papier nachvollziehen kann, kann sie auch
 * nicht widerlegen.
 *
 * Gerechnet wird über Heizminuten je Heizgradtag und nicht über Heizminuten. Ohne diesen
 * Bezug wäre jeder Winter eine eigene Welt: Ein kalter Januar bei 20 Grad hat mehr
 * Heizstunden als ein milder März bei 22, und aus dem Vergleich folgte das Gegenteil des
 * Richtigen.
 *
 * Zwei Bedingungen, sonst wird abgelehnt. Zu wenige Tage, und die Gerade folgt dem
 * Zufall. Zu wenig Abstand zwischen kleinstem und größtem Sollwert, und ihre Steigung ist
 * geraten — genau die Steigung aber ist die ganze Antwort auf „was bringt ein Grad".
 *
 * Abgelehnt wird mit Grund und nicht mit einem Ersatzwert. Eine Faustformel an dieser
 * Stelle sähe aus wie eine Messung und wäre eine Erfindung.
 */
final readonly class SimulationProcedure
{
    /**
     * Die Ausgleichsgerade durch die brauchbaren Tage — oder der Grund, warum es keine gibt.
     *
     * @param list<SimulationPoint> $points         alle Tage, auch die unbrauchbaren
     * @param int                   $minimumPoints  wie viele Tage es mindestens braucht
     * @param float                 $minimumSpread  wie weit die Sollwerte mindestens auseinanderliegen müssen
     */
    public function modelFrom(array $points, int $minimumPoints, float $minimumSpread): SimulationModel
    {
        $usable = array_values(array_filter($points, static fn (SimulationPoint $point): bool => $point->isUsable()));

        if ([] === $usable || \count($usable) < $minimumPoints) {
            return SimulationModel::refused('simulation.refused.too_few_points', $usable);
        }

        $targets = array_map(static fn (SimulationPoint $point): float => $point->target, $usable);
        $spread = max($targets) - min($targets);

        // Auch bei einer auf null gestellten Mindeststreuung: Ohne Abstand hat die Gerade
        // keine Steigung, und die Rechnung teilte durch null.
        if ($spread <= 0.0 || $spread < $minimumSpread) {
            return SimulationModel::refused('simulation.refused.too_little_spread', $usable);
        }

        $rates = array_map(static fn (SimulationPoint $point): float => $point->minutesPerDegreeDay(), $usable);
        $slope = $this->slopeOf($targets, $rates);
        $intercept = $this->mean($rates) - $slope * $this->mean($targets);

        return SimulationModel::of($usable, $slope, $intercept, $spread, $this->deviationOf($targets, $rates, $slope, $intercept));
    }

    /**
     * Die Steigung nach der Methode der kleinsten Quadrate.
     *
     * Der Nenner ist die Streuung der Sollwerte; dass er nicht null ist, hat die Prüfung auf
     * die Mindeststreuung bereits sichergestellt.
     *
     * @param non-empty-list<float> $targets
     * @param non-empty-list<float> $rates
     */
    private function slopeOf(array $targets, array $rates): float
    {
        $meanTarget = $this->mean($targets);
        $meanRate = $this->mean($rates);
        $covariance = 0.0;
        $variance = 0.0;

        foreach ($targets as $index => $target) {
            $distance = $target - $meanTarget;
            $covariance += $distance * ($rates[$index] - $meanRate);
            $variance += $distance ** 2;
        }

        return $covariance / $variance;
    }

    /**
     * Der mittlere Abstand der Tage von der Geraden — die Bandbreite jeder Schätzung.
     *
     * Quadratisch gemittelt und nicht schlicht gemittelt. Ein einzelner weit
     * abliegender Tag soll die Bandbreite erkennbar aufziehen; er ist der Grund, aus dem man
     * einer Punktschätzung hier nicht trauen darf.
     *
     * @param non-empty-list<float> $targets
     * @param non-empty-list<float> $rates
     */
    private function deviationOf(array $targets, array $rates, float $slope, float $intercept): float
    {
        $sum = 0.0;

        foreach ($targets as $index => $target) {
            $sum += ($rates[$index] - ($intercept + $slope * $target)) ** 2;
        }

        return sqrt($sum / \count($targets));
    }

    /**
     * @param non-empty-list<float> $values
     */
    private function mean(array $values): float
    {
        return array_sum($values) / \count($values);
    }
}
