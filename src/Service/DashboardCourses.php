<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Entity\WeatherMeasurement;
use App\Enum\ChartResolution;
use App\Enum\CourseMetric;
use App\Enum\MeasurementMetric;
use App\Enum\TemperatureSource;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\ChartPoint;
use App\ValueObject\ChartSeries;
use App\ValueObject\DailyValue;
use App\ValueObject\DatabaseMoment;
use App\ValueObject\RoomChart;
use App\ValueObject\RoomComparison;
use App\ValueObject\RoomCourse;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Die Verläufe aller Räume für das Raster der Startseite.
 *
 * Eine Abfrage für alle Räume, nicht eine je Raum. Ein Haus mit zwölf Räumen ergäbe
 * sonst zwölf Runden zur Datenbank auf der meistbesuchten Seite der Anwendung — und die
 * dreizehnte, sobald jemand einen Raum anlegt.
 *
 * Alle Kacheln teilen sich eine Skala. Der Zweck des Rasters ist der Vergleich; zwölf
 * eigene Achsen ließen jeden Raum gleich aussehen, und der eine, der aus der Reihe fällt,
 * fiele nicht mehr auf.
 *
 * Die Ventilstellung teilt sich keine Achse mit einer Temperatur. Sie steht in Prozent;
 * auf einer Achse von 18 bis 23 Grad gezeichnet wäre sie eine Linie ohne Bedeutung. Sie
 * bekommt ein eigenes Band am unteren Rand, und die Beschriftung sagt es.
 *
 * Stündliche Mittel bis zu einer Woche, danach Tageswerte aus der Verdichtung. Einzelne
 * Messpunkte wären auf einer fingerbreiten Kachel 288 Punkte am Tag — und nach Ablauf der
 * Rohdatenfrist gäbe es sie ohnehin nicht mehr.
 *
 * Die Heizdauer und das Wetter kommen von außen. Beide entstehen an genau einer Stelle;
 * eine zweite Abfrage hier ergäbe eine zweite Wahrheit.
 */
final readonly class DashboardCourses
{
    /** Etwas Luft über und unter den Werten, damit die Linie nicht am Rand klebt. */
    private const float PADDING = 0.5;

    /** Bis zu diesem Zeitraum wird aus Rohdaten stündlich gemittelt. */
    private const int HOURLY_LIMIT = 7 * 86400;

    /**
     * Der Anteil der Zeichenhöhe, den das Band der Ventilstellung einnimmt.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const float VALVE_BAND = 0.28;

    public function __construct(
        private Connection $database,
    ) {
    }

    /**
     * @param list<RoomComparison>              $comparisons die Räume mit ihrer Belegung
     * @param array<int, array<string, int>>    $heating     Raum → Tag (Y-m-d) → Sekunden
     * @param list<CourseMetric>                $metrics     was gezeichnet werden soll
     * @param array<string, WeatherMeasurement> $weather     Tag (Y-m-d) → Wetter
     *
     * @return list<RoomCourse>
     */
    public function of(
        Property $property,
        AnalysisPeriod $period,
        array $comparisons,
        array $heating,
        array $metrics,
        array $weather = [],
    ): array {
        $resolution = $period->seconds() <= self::HOURLY_LIMIT ? ChartResolution::Hourly : ChartResolution::Daily;
        $zone = new \DateTimeZone($property->getTimezone());
        $measured = $this->wanted($metrics, [CourseMetric::Temperature, CourseMetric::Target, CourseMetric::Valve]);

        $rows = [] === $measured
            ? []
            : (ChartResolution::Daily === $resolution
                ? $this->daily($property, $period, $measured)
                : $this->hourly($property, $period, $measured));

        // Die Außentemperatur läuft in jeder Kachel mit: Der Abstand zwischen drinnen und
        // draußen ist genau das, was man sehen will.
        $outside = \in_array(CourseMetric::Outside, $metrics, true) ? $this->outside($weather) : [];

        [$lowest, $highest] = $this->bounds($rows, $outside);
        $days = $period->eachDay($zone);

        $courses = [];

        foreach ($comparisons as $comparison) {
            $room = $comparison->room();
            $id = (int) $room->getId();
            $entries = [...($rows[$id] ?? []), ...$outside];

            $courses[] = new RoomCourse(
                $room,
                $resolution,
                $this->series($entries, $period, $resolution, $lowest, $highest),
                $this->heatingPerDay($days, $this->measuredDays($rows[$id] ?? [], $zone), $heating[$id] ?? []),
                $comparison->current->coverage(),
            );
        }

        return $courses;
    }

    /**
     * Der Schnitt aus dem Gewünschten und dem, was aus den Messreihen kommt.
     *
     * @param list<CourseMetric> $metrics
     * @param list<CourseMetric> $available
     *
     * @return list<CourseMetric>
     */
    private function wanted(array $metrics, array $available): array
    {
        return array_values(array_filter(
            $available,
            static fn (CourseMetric $metric): bool => \in_array($metric, $metrics, true),
        ));
    }

    /**
     * Die Außentemperatur als Reihe — ein Punkt je Tag, auf die Tagesmitte gesetzt.
     *
     * @param array<string, WeatherMeasurement> $weather
     *
     * @return list<array{metric: string, moment: \DateTimeImmutable, value: float}>
     */
    private function outside(array $weather): array
    {
        $entries = [];

        foreach ($weather as $day) {
            $entries[] = [
                'metric' => CourseMetric::Outside->value,
                'moment' => $day->getDay()->setTime(12, 0),
                'value' => $day->getMean(),
            ];
        }

        usort($entries, static fn (array $left, array $right): int => $left['moment'] <=> $right['moment']);

        return $entries;
    }

    /**
     * Die Tage, an denen dieser Raum überhaupt etwas gemeldet hat.
     *
     * Sie unterscheiden „nicht geheizt" von „nichts gemessen". Ein Balken der Höhe null
     * an einem Tag ohne Messung behauptete eine ruhige Heizung, wo in Wahrheit die Aufnahme
     * ausgefallen war.
     *
     * @param list<array{metric: string, moment: \DateTimeImmutable, value: float}> $entries
     *
     * @return array<string, true>
     */
    private function measuredDays(array $entries, \DateTimeZone $zone): array
    {
        $days = [];

        foreach ($entries as $entry) {
            $days[$entry['moment']->setTimezone($zone)->format('Y-m-d')] = true;
        }

        return $days;
    }

    /**
     * Die Heizstunden je Tag — für Tage ohne Messung bleibt die Auskunft offen.
     *
     * @param list<\DateTimeImmutable> $days
     * @param array<string, true>      $measured
     * @param array<string, int>       $seconds
     *
     * @return list<DailyValue>
     */
    private function heatingPerDay(array $days, array $measured, array $seconds): array
    {
        return array_map(
            static fn (\DateTimeImmutable $day): DailyValue => new DailyValue(
                $day,
                isset($measured[$day->format('Y-m-d')])
                    ? round(($seconds[$day->format('Y-m-d')] ?? 0) / 3600, 2)
                    : null,
            ),
            $days,
        );
    }

    /**
     * Die Grenzen der Temperaturachse.
     *
     * Die Ventilstellung zählt nicht mit. Ihre 0 bis 100 Prozent zögen eine Achse aus
     * Raumtemperaturen so weit auseinander, dass von den Temperaturen nichts mehr zu sehen
     * wäre.
     *
     * @param array<int, list<array{metric: string, moment: \DateTimeImmutable, value: float}>> $rows
     * @param list<array{metric: string, moment: \DateTimeImmutable, value: float}>            $outside
     *
     * @return array{?float, ?float}
     */
    private function bounds(array $rows, array $outside): array
    {
        $values = [];

        foreach ([...array_values($rows), $outside] as $entries) {
            foreach ($entries as $entry) {
                if (CourseMetric::Valve->value !== $entry['metric']) {
                    $values[] = $entry['value'];
                }
            }
        }

        return [] === $values
            ? [null, null]
            : [floor(min($values)) - self::PADDING, ceil(max($values)) + self::PADDING];
    }

    /**
     * @param list<array{metric: string, moment: \DateTimeImmutable, value: float}> $entries
     *
     * @return list<ChartSeries>
     */
    private function series(array $entries, AnalysisPeriod $period, ChartResolution $resolution, ?float $lowest, ?float $highest): array
    {
        $grouped = [];

        foreach ($entries as $entry) {
            $grouped[$entry['metric']][] = $entry;
        }

        $series = [];
        $number = 0;

        foreach ($grouped as $metric => $points) {
            $threshold = $resolution->gapSecondsFor(array_map(
                static fn (array $point): int => $point['moment']->getTimestamp(),
                $points,
            ));

            $series[] = new ChartSeries(
                (string) $metric,
                (string) $metric,
                ++$number,
                $this->segments($points, $period, $threshold, $lowest, $highest),
                MeasurementMetric::tryFrom((string) $metric)?->holdsValue() ?? false,
                $threshold / max(1, $period->seconds()) * RoomChart::WIDTH,
            );
        }

        return $series;
    }

    /**
     * Zerlegt eine Reihe an jeder Datenlücke — eine durchgezogene Linie über einen
     * ausgefallenen Tag behauptete Messwerte, die es nicht gibt.
     *
     * @param list<array{metric: string, moment: \DateTimeImmutable, value: float}> $points
     *
     * @return list<list<ChartPoint>>
     */
    private function segments(array $points, AnalysisPeriod $period, int $threshold, ?float $lowest, ?float $highest): array
    {
        $segments = [];
        $current = [];
        $previous = null;

        foreach ($points as $point) {
            if (null !== $previous && $point['moment']->getTimestamp() - $previous > $threshold) {
                $segments[] = $current;
                $current = [];
            }

            $current[] = new ChartPoint(
                $point['moment'],
                $point['value'],
                $this->x($point['moment'], $period),
                CourseMetric::Valve->value === $point['metric']
                    ? $this->valveY($point['value'])
                    : $this->y($point['value'], $lowest, $highest),
            );

            $previous = $point['moment']->getTimestamp();
        }

        if ([] !== $current) {
            $segments[] = $current;
        }

        return $segments;
    }

    private function x(\DateTimeImmutable $moment, AnalysisPeriod $period): float
    {
        return ($moment->getTimestamp() - $period->from->getTimestamp()) / max(1, $period->seconds()) * RoomChart::WIDTH;
    }

    /**
     * Oben ist warm: In der Zeichnung wächst y nach unten, in der Anschauung nach oben.
     */
    private function y(float $value, ?float $lowest, ?float $highest): float
    {
        $span = ($highest ?? 1.0) - ($lowest ?? 0.0);

        return $span <= 0.0
            ? RoomChart::HEIGHT / 2
            : RoomChart::HEIGHT - ($value - ($lowest ?? 0.0)) / $span * RoomChart::HEIGHT;
    }

    /**
     * Die Ventilstellung im eigenen Band am unteren Rand: 0 Prozent unten, 100 Prozent an
     * der Oberkante des Bandes.
     */
    private function valveY(float $percent): float
    {
        $band = RoomChart::HEIGHT * self::VALVE_BAND;

        return RoomChart::HEIGHT - max(0.0, min(100.0, $percent)) / 100 * $band;
    }

    /**
     * Stündliche Mittel aus den Rohdaten, je Raum und Größe.
     *
     * @param list<CourseMetric> $metrics
     *
     * @return array<int, list<array{metric: string, moment: \DateTimeImmutable, value: float}>>
     */
    private function hourly(Property $property, AnalysisPeriod $period, array $metrics): array
    {
        // Die Temperatur je Stunde aus dem besten Rang, der in dieser Stunde gemessen hat: Fällt
        // der Wandfühler aus, übernimmt der Regler, und die Linie reißt nicht ab.
        $rows = $this->database->fetchAllAssociative(
            \sprintf(
                "WITH points AS (
                    SELECT a.room_id, m.metric, date_trunc('hour', m.measured_at) AS moment, m.value, %1\$s AS source
                    FROM app_measurement m
                    JOIN app_smart_home_device d ON d.id = m.device_id
                    JOIN app_device_room_assignment a
                        ON a.device_id = m.device_id
                        AND a.valid_from <= m.measured_at
                        AND (a.valid_until IS NULL OR a.valid_until > m.measured_at)
                    JOIN app_room r ON r.id = a.room_id
                    WHERE r.property_id = :property
                      AND r.active = TRUE
                      AND m.metric IN (:metrics)
                      AND m.measured_at >= CAST(:from AS timestamptz)
                      AND m.measured_at < CAST(:until AS timestamptz)
                 ),
                 best AS (
                    SELECT room_id, moment, MIN(source) AS source
                    FROM points
                    WHERE metric = :temperature AND source <> %2\$d
                    GROUP BY room_id, moment
                 )
                 SELECT p.room_id AS room, p.metric AS metric, p.moment AS moment, AVG(p.value) AS value
                 FROM points p
                 LEFT JOIN best b ON b.room_id = p.room_id AND b.moment = p.moment
                 WHERE p.metric <> :temperature OR p.source = b.source
                 GROUP BY p.room_id, p.metric, p.moment
                 ORDER BY p.room_id, p.metric, p.moment",
                TemperatureSource::rankOf('d'),
                TemperatureSource::Unused->value,
            ),
            [
                'temperature' => MeasurementMetric::Temperature->value,
                'property' => (int) $property->getId(),
                'metrics' => array_map(self::measurementName(...), $metrics),
                'from' => $period->from->format('Y-m-d H:i:sP'),
                'until' => $period->until->format('Y-m-d H:i:sP'),
            ],
            ['metrics' => ArrayParameterType::STRING],
        );

        return $this->grouped($rows, static fn (array $row): array => [
            ['metric' => (string) $row['metric'], 'value' => (float) $row['value']],
        ], midday: false);
    }

    /**
     * Tageswerte aus der Verdichtung — der einzige Weg, der auch nach dem Ablauf der
     * Rohdatenfrist noch etwas zeigt.
     *
     * @param list<CourseMetric> $metrics
     *
     * @return array<int, list<array{metric: string, moment: \DateTimeImmutable, value: float}>>
     */
    private function daily(Property $property, AnalysisPeriod $period, array $metrics): array
    {
        $rows = $this->database->fetchAllAssociative(
            'SELECT s.room_id AS room, s.day AS moment,
                    s.temperature_average AS temperature, s.target_average AS target,
                    s.valve_average AS valve
             FROM app_daily_statistic s
             JOIN app_room r ON r.id = s.room_id
             WHERE r.property_id = :property
               AND r.active = TRUE
               AND s.day >= CAST(:from AS date)
               AND s.day < CAST(:until AS date)
             ORDER BY s.room_id, s.day',
            [
                'property' => (int) $property->getId(),
                'from' => $period->from->format('Y-m-d'),
                'until' => $period->until->format('Y-m-d'),
            ],
        );

        $wanted = array_map(static fn (CourseMetric $metric): string => $metric->value, $metrics);

        return $this->grouped($rows, static function (array $row) use ($wanted): array {
            $values = [];

            foreach ([CourseMetric::Temperature, CourseMetric::Target, CourseMetric::Valve] as $metric) {
                $column = $metric->value;

                if (\in_array($column, $wanted, true) && null !== ($row[$column] ?? null)) {
                    $values[] = ['metric' => $column, 'value' => (float) $row[$column]];
                }
            }

            return $values;
        }, midday: true);
    }

    /**
     * Der Name der Größe in der Messwerttabelle.
     */
    private static function measurementName(CourseMetric $metric): string
    {
        return match ($metric) {
            CourseMetric::Temperature => MeasurementMetric::Temperature->value,
            CourseMetric::Target => MeasurementMetric::Target->value,
            CourseMetric::Valve => MeasurementMetric::Valve->value,
            CourseMetric::Outside => MeasurementMetric::Temperature->value,
        };
    }

    /**
     * Ordnet die Zeilen den Räumen zu und bringt sie in die Reihenfolge der Größen.
     *
     * Ein Tageswert gehört in die Mitte seines Tages. Am Tagesanfang gezeichnet liefe
     * die Linie der Wirklichkeit um zwölf Stunden voraus.
     *
     * @param list<array<string, mixed>>                                                $rows
     * @param callable(array<string, mixed>): list<array{metric: string, value: float}> $extract
     * @param bool                                                                      $midday ob es Tageswerte sind
     *
     * @return array<int, list<array{metric: string, moment: \DateTimeImmutable, value: float}>>
     */
    private function grouped(array $rows, callable $extract, bool $midday): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            $moment = DatabaseMoment::orNull($row['moment']);

            if (null === $moment) {
                continue;
            }

            // Ein Tageswert trägt keine Uhrzeit; er wird auf die Tagesmitte gesetzt.
            $moment = $midday ? $moment->setTime(12, 0) : $moment;

            foreach ($extract($row) as $value) {
                $grouped[(int) $row['room']][] = [
                    'metric' => $value['metric'],
                    'moment' => $moment,
                    'value' => $value['value'],
                ];
            }
        }

        foreach ($grouped as $room => $entries) {
            usort($entries, static fn (array $left, array $right): int => [$left['metric'], $left['moment']] <=> [$right['metric'], $right['moment']]);
            $grouped[$room] = $entries;
        }

        return $grouped;
    }
}
