<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Entity\WeatherMeasurement;
use App\Enum\CourseMetric;
use App\Enum\MeasurementMetric;
use App\Repository\WeatherMeasurementRepository;
use App\ValueObject\ActivityScatter;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\Change;
use App\ValueObject\DailyValue;
use App\ValueObject\DashboardMetric;
use App\ValueObject\DashboardSummary;
use App\ValueObject\RoomComparison;
use App\ValueObject\RoomCourse;
use App\ValueObject\ScatterDot;

/**
 * Der Überblick der Startseite: Kennzahlen, Ausreißer, Verläufe und das Wetter dazu.
 *
 * Dieselben Zahlen wie in der Auswertung, nur anders dargestellt. Der Rechenweg liegt in
 * `RoomAnalysis`, die Heizdauer in `HeatingActivityReader`, die Heizgradtage in
 * `DegreeDays`. Ein eigener Weg hier ergäbe nach der ersten Änderung an der Verdichtung
 * eine zweite Wahrheit — und niemand könnte sagen, welche gilt.
 *
 * Die Zahl der Abfragen hängt nicht an der Zahl der Räume. Sonst kostete jeder neue Raum
 * eine weitere Runde zur Datenbank auf der meistbesuchten Seite der Anwendung.
 */
final readonly class DashboardOverview
{
    /** Das Zeichenraster des Streudiagramms, 100 mal 60 wie das viewBox seiner Vorlage. */
    private const float SCATTER_WIDTH = 100.0;
    private const float SCATTER_HEIGHT = 60.0;

    /** Etwas Luft, damit ein Punkt nicht auf dem Rahmen sitzt. */
    private const float SCATTER_PADDING = 3.0;

    public function __construct(
        private RoomAnalysis $analysis,
        private HeatingActivityReader $activity,
        private DashboardCourses $courses,
        private OutlierDetection $outliers,
        private WeatherMeasurementRepository $weather,
        private DegreeDays $degreeDays,
    ) {
    }

    /**
     * @param list<CourseMetric> $metrics welche Reihen gezeichnet werden sollen
     * @param list<int>          $order   die gewählte Reihenfolge der Räume
     */
    public function of(Property $property, AnalysisPeriod $period, array $metrics = [], array $order = []): DashboardSummary
    {
        $metrics = [] === $metrics ? CourseMetric::standard() : $metrics;

        $zone = new \DateTimeZone($property->getTimezone());
        $days = $period->eachDay($zone);

        $comparisons = $this->analysis->compare($property, $period);
        $heating = $this->activity->perDay($property, $period->from, $period->until);
        $weather = $this->byDay($this->weather->findBetween($property, $period->from, $period->until));
        $before = null === $period->previous
            ? []
            : $this->byDay($this->weather->findBetween($property, $period->previous->from, $period->previous->until));

        $courses = $this->courses->of($property, $period, $comparisons, $heating, $metrics, $weather);

        $hours = $this->hoursPerDay($days, $courses);

        return new DashboardSummary(
            $period,
            [
                $this->indoorTemperature($comparisons, $courses, $zone, $days),
                $this->heatingActivity($comparisons, $hours),
                $this->degreeDayMetric($days, $weather, $before),
                $this->outsideTemperature($days, $weather, $before),
            ],
            $this->outliers->in($comparisons),
            $courses,
            $this->scatter($days, $weather, $hours),
            [] !== $weather,
            $order,
        );
    }

    /**
     * Die mittlere Innentemperatur über alle Räume.
     *
     * Gewichtet nach Messpunkten. Ein Raum, der die halbe Woche nichts gemeldet hat,
     * zöge das Mittel sonst mit dem vollen Gewicht eines vollständigen Raums.
     *
     * @param list<RoomComparison>     $comparisons
     * @param list<RoomCourse>         $courses
     * @param list<\DateTimeImmutable> $days
     */
    private function indoorTemperature(array $comparisons, array $courses, \DateTimeZone $zone, array $days): DashboardMetric
    {
        $now = $this->weighted(array_map(
            static fn (RoomComparison $comparison): array => [$comparison->current->temperatureAverage, $comparison->current->samples],
            $comparisons,
        ));

        $before = $this->weighted(array_map(
            static fn (RoomComparison $comparison): array => [$comparison->previous?->temperatureAverage, $comparison->previous->samples ?? 0],
            $comparisons,
        ));

        return new DashboardMetric(
            'dashboard.metric.indoor',
            'measure.celsius',
            'temperature-half',
            $now,
            new Change($before, $now),
            $this->temperaturePerDay($courses, $zone, $days),
            zeroBased: false,
        );
    }

    /**
     * Die Heizdauer aller Räume zusammen.
     *
     * @param list<RoomComparison> $comparisons
     * @param list<DailyValue>     $hours
     */
    private function heatingActivity(array $comparisons, array $hours): DashboardMetric
    {
        $now = null;
        $before = null;

        foreach ($comparisons as $comparison) {
            // Ohne Messung keine Heizdauer. Null Stunden sind eine Aussage über einen
            // Raum, der gemessen hat und nicht heizte — nicht über einen, von dem nichts
            // ankam.
            if (!$comparison->current->isEmpty()) {
                $now = ($now ?? 0.0) + $comparison->current->heatingSeconds / 3600;
            }

            if (null !== $comparison->previous && !$comparison->previous->isEmpty()) {
                $before = ($before ?? 0.0) + $comparison->previous->heatingSeconds / 3600;
            }
        }

        return new DashboardMetric(
            'dashboard.metric.heating',
            'measure.hours',
            'fire',
            null === $now ? null : round($now, 1),
            new Change(
                null === $before ? null : round($before, 1),
                null === $now ? null : round($now, 1),
            ),
            $hours,
            note: 'dashboard.metric.heating_note',
        );
    }

    /**
     * Die Heizgradtage des Zeitraums.
     *
     * Ohne die Grenzwerte ist die Zahl nicht vergleichbar. Sie stehen deshalb als
     * Hinweis darunter und nicht in einer Einstellungsmaske, die niemand aufschlägt.
     *
     * @param list<\DateTimeImmutable>            $days
     * @param array<string, WeatherMeasurement>   $weather
     * @param array<string, WeatherMeasurement>   $before
     */
    private function degreeDayMetric(array $days, array $weather, array $before): DashboardMetric
    {
        $sum = $this->sum($weather, static fn (WeatherMeasurement $day): float => $day->getDegreeDays());
        $previous = $this->sum($before, static fn (WeatherMeasurement $day): float => $day->getDegreeDays());

        return new DashboardMetric(
            'dashboard.metric.degree_days',
            'measure.kelvin_days',
            'snowflake',
            $sum,
            new Change($previous, $sum),
            $this->perDay($days, $weather, static fn (WeatherMeasurement $day): float => $day->getDegreeDays()),
            note: 'dashboard.metric.degree_days_note',
            noteValues: [
                '%limit%' => $this->degreeDays->heatingLimit(),
                '%reference%' => $this->degreeDays->reference(),
            ],
        );
    }

    /**
     * Die mittlere Außentemperatur des Zeitraums.
     *
     * @param list<\DateTimeImmutable>          $days
     * @param array<string, WeatherMeasurement> $weather
     * @param array<string, WeatherMeasurement> $before
     */
    private function outsideTemperature(array $days, array $weather, array $before): DashboardMetric
    {
        $now = $this->mean($weather);
        $previous = $this->mean($before);

        return new DashboardMetric(
            'dashboard.metric.outside',
            'measure.celsius',
            'cloud',
            $now,
            new Change($previous, $now),
            $this->perDay($days, $weather, static fn (WeatherMeasurement $day): float => $day->getMean()),
            zeroBased: false,
            note: [] === $weather ? 'dashboard.metric.no_weather' : null,
        );
    }

    /**
     * Heizbedarf gegen Heizdauer, ein Punkt je Tag mit Wetterwert.
     *
     * @param list<\DateTimeImmutable>          $days
     * @param array<string, WeatherMeasurement> $weather
     * @param list<DailyValue>                  $hours
     */
    private function scatter(array $days, array $weather, array $hours): ActivityScatter
    {
        /** @var list<array{0: \DateTimeImmutable, 1: float, 2: float}> $pairs */
        $pairs = [];
        $byDay = [];

        foreach ($hours as $entry) {
            $byDay[$entry->day->format('Y-m-d')] = $entry->value;
        }

        foreach ($days as $day) {
            $key = $day->format('Y-m-d');
            $measured = $weather[$key] ?? null;
            $heated = $byDay[$key] ?? null;

            // Ohne Wetterwert kein Punkt: bei null eingezeichnet behauptete der Tag ein
            // mildes Wetter, das nie gemessen wurde.
            if (null !== $measured && null !== $heated) {
                $pairs[] = [$day, $measured->getDegreeDays(), $heated];
            }
        }

        if ([] === $pairs) {
            return new ActivityScatter();
        }

        $highestDegreeDays = max(array_map(static fn (array $pair): float => $pair[1], $pairs));
        $highestHours = max(array_map(static fn (array $pair): float => $pair[2], $pairs));

        return new ActivityScatter(
            array_map(
                fn (array $pair): ScatterDot => new ScatterDot(
                    $pair[0],
                    $pair[1],
                    $pair[2],
                    $this->scaled($pair[1], $highestDegreeDays, self::SCATTER_WIDTH),
                    self::SCATTER_HEIGHT - $this->scaled($pair[2], $highestHours, self::SCATTER_HEIGHT),
                ),
                $pairs,
            ),
            $highestDegreeDays,
            $highestHours,
        );
    }

    /**
     * Ein Wert auf dem Zeichenraster, mit etwas Luft an beiden Rändern.
     */
    private function scaled(float $value, float $highest, float $extent): float
    {
        $usable = $extent - 2 * self::SCATTER_PADDING;

        return round(self::SCATTER_PADDING + ($highest <= 0.0 ? $usable / 2 : $value / $highest * $usable), 2);
    }

    /**
     * Die Heizstunden aller Räume je Tag.
     *
     * Ein Tag, an dem kein Raum etwas gemeldet hat, bleibt offen. Als null Stunden
     * verbucht sähe ein Ausfall der Aufnahme aus wie ein Tag ohne Heizbedarf — und stünde
     * im Streudiagramm als Punkt, den es nie gab.
     *
     * @param list<\DateTimeImmutable> $days
     * @param list<RoomCourse>         $courses
     *
     * @return list<DailyValue>
     */
    private function hoursPerDay(array $days, array $courses): array
    {
        $totals = [];

        foreach ($courses as $course) {
            foreach ($course->heating as $entry) {
                if ($entry->isKnown()) {
                    $key = $entry->day->format('Y-m-d');
                    $totals[$key] = ($totals[$key] ?? 0.0) + (float) $entry->value;
                }
            }
        }

        return array_map(
            static fn (\DateTimeImmutable $day): DailyValue => new DailyValue(
                $day,
                \array_key_exists($day->format('Y-m-d'), $totals) ? round($totals[$day->format('Y-m-d')], 2) : null,
            ),
            $days,
        );
    }

    /**
     * Das Tagesmittel der Innentemperatur über alle Räume.
     *
     * Aus denselben Punkten, die auch gezeichnet werden. Eine eigene Abfrage dafür
     * könnte etwas anderes ergeben als die Linien darunter.
     *
     * @param list<RoomCourse>         $courses
     * @param list<\DateTimeImmutable> $days
     *
     * @return list<DailyValue>
     */
    private function temperaturePerDay(array $courses, \DateTimeZone $zone, array $days): array
    {
        $sums = [];
        $counts = [];

        foreach ($courses as $course) {
            foreach ($course->series as $series) {
                if (MeasurementMetric::Temperature->value !== $series->kind) {
                    continue;
                }

                foreach ($series->points() as $point) {
                    $key = $point->moment->setTimezone($zone)->format('Y-m-d');
                    $sums[$key] = ($sums[$key] ?? 0.0) + $point->value;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }
        }

        return array_map(
            static fn (\DateTimeImmutable $day): DailyValue => new DailyValue(
                $day,
                isset($counts[$day->format('Y-m-d')])
                    ? round($sums[$day->format('Y-m-d')] / $counts[$day->format('Y-m-d')], 2)
                    : null,
            ),
            $days,
        );
    }

    /**
     * @param list<\DateTimeImmutable>            $days
     * @param array<string, WeatherMeasurement>   $weather
     * @param callable(WeatherMeasurement): float $value
     *
     * @return list<DailyValue>
     */
    private function perDay(array $days, array $weather, callable $value): array
    {
        return array_map(
            static function (\DateTimeImmutable $day) use ($weather, $value): DailyValue {
                $measured = $weather[$day->format('Y-m-d')] ?? null;

                return new DailyValue($day, null === $measured ? null : $value($measured));
            },
            $days,
        );
    }

    /**
     * Der Wettertag ist ein Kalenderdatum: In eine Zeitzone gerechnet rutschte er westlich
     * von Greenwich auf den Vortag.
     *
     * @param list<WeatherMeasurement> $days
     *
     * @return array<string, WeatherMeasurement>
     */
    private function byDay(array $days): array
    {
        $byDay = [];

        foreach ($days as $day) {
            $byDay[$day->getDay()->format('Y-m-d')] = $day;
        }

        return $byDay;
    }

    /**
     * @param array<string, WeatherMeasurement>   $weather
     * @param callable(WeatherMeasurement): float $value
     */
    private function sum(array $weather, callable $value): ?float
    {
        if ([] === $weather) {
            return null;
        }

        return round(array_sum(array_map($value, array_values($weather))), 1);
    }

    /**
     * @param array<string, WeatherMeasurement> $weather
     */
    private function mean(array $weather): ?float
    {
        if ([] === $weather) {
            return null;
        }

        $means = array_map(static fn (WeatherMeasurement $day): float => $day->getMean(), array_values($weather));

        return round(array_sum($means) / \count($means), 1);
    }

    /**
     * Ein nach Messpunkten gewichtetes Mittel — oder nichts, wenn nichts gemessen wurde.
     *
     * @param list<array{0: ?float, 1: int}> $values Wert und sein Gewicht
     */
    private function weighted(array $values): ?float
    {
        $sum = 0.0;
        $weight = 0;

        foreach ($values as [$value, $samples]) {
            if (null !== $value && $samples > 0) {
                $sum += $value * $samples;
                $weight += $samples;
            }
        }

        return 0 === $weight ? null : round($sum / $weight, 1);
    }
}
