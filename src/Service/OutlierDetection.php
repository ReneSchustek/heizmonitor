<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\OutlierKind;
use App\ValueObject\Change;
use App\ValueObject\Outlier;
use App\ValueObject\RoomComparison;
use App\ValueObject\RoomMetrics;

/**
 * Welcher Raum aus der Reihe der übrigen fällt.
 *
 * Median und Median der absoluten Abweichungen, nicht Mittelwert und Standardabweichung.
 * Beide letzteren zieht genau der Ausreißer mit, den sie finden sollen: Ein Raum mit der
 * zehnfachen Heizdauer hebt den Mittelwert so weit an, dass er selbst nicht mehr auffällt —
 * und schiebt dafür die unauffälligen Räume an den Rand.
 *
 * Unter vier Räumen wird nicht verglichen. Ein Median aus drei Zahlen findet keinen
 * Ausreißer, er erklärt einen zum Ausreißer.
 *
 * Schlecht belegte Zeiträume bleiben außen vor. Ein Raum, dessen Thermostat die halbe
 * Woche nichts gemeldet hat, hat die halbe Heizdauer — das ist eine Datenlücke und kein
 * Verhalten.
 *
 * Ohne Datenbank prüfbar. Die Rechnung entscheidet, was auf der Startseite hervorgehoben
 * wird; sie muss sich von Hand nachvollziehen lassen.
 */
final readonly class OutlierDetection
{
    /**
     * Ab diesem Vielfachen der Vergleichsabweichung (`scale()`) gilt ein Raum als Ausreißer.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    public const float THRESHOLD = 3.0;

    /** Unter so vielen vergleichbaren Räumen wird nicht verglichen. */
    public const int MINIMUM_ROOMS = 4;

    /**
     * @param list<RoomComparison> $comparisons
     *
     * @return list<Outlier> der auffälligste zuerst
     */
    public function in(array $comparisons): array
    {
        $outliers = [];

        foreach (OutlierKind::cases() as $kind) {
            foreach ($this->ofKind($kind, $comparisons) as $outlier) {
                $outliers[] = $outlier;
            }
        }

        usort($outliers, static fn (Outlier $left, Outlier $right): int => $right->distance <=> $left->distance);

        return $outliers;
    }

    /**
     * @param list<RoomComparison> $comparisons
     *
     * @return list<Outlier>
     */
    private function ofKind(OutlierKind $kind, array $comparisons): array
    {
        $comparable = array_values(array_filter(
            $comparisons,
            fn (RoomComparison $comparison): bool => null !== $this->value($kind, $comparison->current),
        ));

        if (\count($comparable) < self::MINIMUM_ROOMS) {
            return [];
        }

        $values = array_map(
            fn (RoomComparison $comparison): float => (float) $this->value($kind, $comparison->current),
            $comparable,
        );

        $median = self::median($values);
        $scale = self::scale($values, $median);

        if (null === $scale) {
            return [];
        }

        $outliers = [];

        foreach ($comparable as $index => $comparison) {
            $distance = abs($values[$index] - $median) / $scale;

            if ($distance >= self::THRESHOLD) {
                $outliers[] = new Outlier(
                    $comparison->room(),
                    $kind,
                    $values[$index],
                    $median,
                    round($distance, 1),
                    $this->change($kind, $comparison),
                );
            }
        }

        return $outliers;
    }

    /**
     * Die verglichene Zahl eines Raums — oder nichts, wenn er nicht vergleichbar ist.
     *
     * Ohne tragfähige Belegung kein Vergleich. Die Grenze dafür zieht `RoomMetrics`
     * selbst; hier wird sie nur angewandt.
     */
    private function value(OutlierKind $kind, RoomMetrics $metrics): ?float
    {
        if ($metrics->isEmpty() || !$metrics->isWellCovered()) {
            return null;
        }

        return match ($kind) {
            OutlierKind::HeatingActivity => $metrics->heatingSeconds / 3600,
            OutlierKind::Temperature => $metrics->temperatureAverage,
            OutlierKind::TargetDeviation => $metrics->deviation(),
        };
    }

    private function change(OutlierKind $kind, RoomComparison $comparison): Change
    {
        return match ($kind) {
            OutlierKind::HeatingActivity => $comparison->heating(),
            OutlierKind::Temperature => $comparison->temperature(),
            OutlierKind::TargetDeviation => new Change(
                $comparison->previous?->deviation(),
                $comparison->current->deviation(),
            ),
        };
    }

    /**
     * Der Maßstab, an dem der Abstand gemessen wird.
     *
     * Zuerst der Median der absoluten Abweichungen vom Median. Er ist gegen einzelne
     * Ausreißer unempfindlich — anders als die Standardabweichung, die der Ausreißer selbst
     * aufbläht.
     *
     * Ist er null, tritt die mittlere absolute Abweichung an seine Stelle. Der Fall ist häufiger,
     * als er klingt: Heizen fünf von sechs Räumen gar nicht, ist der Median null und die
     * Hälfte der Abstände ebenfalls — der eine heizende Raum bliebe unerkannt.
     *
     * Sind alle Zahlen gleich, gibt es keinen Ausreißer und keinen Maßstab, an dem sich
     * einer messen ließe.
     *
     * @param list<float> $values
     */
    private static function scale(array $values, float $median): ?float
    {
        $distances = array_map(static fn (float $value): float => abs($value - $median), $values);
        $scale = self::median($distances);

        if ($scale <= 0.0) {
            $scale = array_sum($distances) / \count($distances);
        }

        return $scale > 0.0 ? $scale : null;
    }

    /**
     * @param list<float> $values nicht leer
     */
    private static function median(array $values): float
    {
        sort($values);
        $count = \count($values);
        $middle = intdiv($count, 2);

        return 0 === $count % 2
            ? ($values[$middle - 1] + $values[$middle]) / 2
            : $values[$middle];
    }
}
