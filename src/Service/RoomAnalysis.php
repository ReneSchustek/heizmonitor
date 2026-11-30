<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Entity\Room;
use App\Enum\MeasurementMetric;
use App\Enum\MetricSource;
use App\Enum\StatisticScope;
use App\Repository\RoomRepository;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\IntervalSummary;
use App\ValueObject\RoomComparison;
use App\ValueObject\RoomMetrics;
use Doctrine\DBAL\Connection;

/**
 * Die Kennzahlen aller Räume über einen Zeitraum — und der Vergleich mit dem Vorzeitraum.
 *
 * Der Weg hängt am Zeitraum. Liegt er auf ganzen Tagen, tragen die verdichteten
 * Tageskennzahlen die Auswertung: Ein Jahresvergleich liest dann 730 Zeilen statt Millionen.
 * Ist ein Tag angebrochen, wird über die Rohdaten gerechnet — mit derselben Rechnung, die
 * auch die Verdichtung benutzt.
 *
 * Welcher Weg es war, steht am Ergebnis. Aus Tageskennzahlen gerechnet ist etwas
 * anderes als aus Rohdaten, und wer beides vergleicht, soll es wissen.
 *
 * Gerechnet wird in der Datenbank. Eine PHP-Schleife über ein Jahr Messwerte holte
 * Millionen Zeilen über die Verbindung, um sie zu addieren.
 */
final readonly class RoomAnalysis
{
    public function __construct(
        private Connection $database,
        private RoomRepository $rooms,
        private MeasurementWindow $window,
        private HeatingActivityReader $activity,
    ) {
    }

    /**
     * @return list<RoomMetrics>
     */
    public function of(Property $property, AnalysisPeriod $period): array
    {
        $source = $period->coversWholeDays() ? MetricSource::Aggregate : MetricSource::Raw;
        $rows = MetricSource::Aggregate === $source
            ? $this->fromStatistics($property, $period)
            : $this->fromMeasurements($property, $period);

        // Die Heizaktivität kommt aus der einen Stelle, an der sie aus Intervallen
        // entsteht — dieselbe, aus der auch die Gegenüberstellung liest.
        $heating = $this->activity->between($property, $period->from, $period->until);

        return array_map(
            fn (Room $room): RoomMetrics => $this->metrics(
                $room,
                $period,
                $source,
                $rows[(int) $room->getId()] ?? null,
                ($heating[(int) $room->getId()] ?? new IntervalSummary())->seconds,
            ),
            $this->rooms->findActiveFor($property),
        );
    }

    /**
     * @return list<RoomComparison>
     */
    public function compare(Property $property, AnalysisPeriod $period): array
    {
        $current = $this->of($property, $period);
        $previous = null === $period->previous ? [] : $this->byRoom($this->of($property, $period->previous));

        return array_map(
            static fn (RoomMetrics $metrics): RoomComparison => new RoomComparison(
                $metrics,
                $previous[(int) $metrics->room->getId()] ?? null,
            ),
            $current,
        );
    }

    /**
     * @param list<RoomMetrics> $metrics
     *
     * @return array<int, RoomMetrics>
     */
    private function byRoom(array $metrics): array
    {
        $byRoom = [];

        foreach ($metrics as $entry) {
            $byRoom[(int) $entry->room->getId()] = $entry;
        }

        return $byRoom;
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private function metrics(Room $room, AnalysisPeriod $period, MetricSource $source, ?array $row, int $heating): RoomMetrics
    {
        if (null === $row) {
            return new RoomMetrics($room, $period, $source, heatingSeconds: $heating);
        }

        return new RoomMetrics(
            $room,
            $period,
            $source,
            (int) $row['samples'],
            (int) $row['days'],
            self::number($row['t_avg']),
            self::number($row['t_min']),
            self::number($row['t_max']),
            self::number($row['t_med']),
            self::number($row['s_avg']),
            (int) round((float) $row['above']),
            (int) round((float) $row['below']),
            $heating,
        );
    }

    /**
     * Der schnelle Weg: die verdichteten Tageskennzahlen.
     *
     * Gemittelt wird gewichtet. Ein Tag mit 288 Messpunkten wiegt schwerer als einer
     * mit zwölf; ungewichtet zählte ein halb ausgefallener Tag so viel wie ein
     * vollständiger.
     *
     * Der Median ist der Median der Tagesmediane. Der Median aller Messpunkte eines
     * Jahres ließe sich aus Tageswerten nicht bilden — dafür müssten die Rohdaten gelesen
     * werden, und irgendwann gibt es sie nicht mehr.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fromStatistics(Property $property, AnalysisPeriod $period): array
    {
        $rows = $this->database->fetchAllAssociative(
            'SELECT s.room_id AS room,
                    SUM(s.samples) AS samples,
                    COUNT(*) AS days,
                    SUM(s.temperature_average * s.samples) FILTER (WHERE s.temperature_average IS NOT NULL)
                        / NULLIF(SUM(s.samples) FILTER (WHERE s.temperature_average IS NOT NULL), 0) AS t_avg,
                    MIN(s.temperature_minimum) AS t_min,
                    MAX(s.temperature_maximum) AS t_max,
                    percentile_cont(0.5) WITHIN GROUP (ORDER BY s.temperature_median::double precision) AS t_med,
                    SUM(s.target_average * s.samples) FILTER (WHERE s.target_average IS NOT NULL)
                        / NULLIF(SUM(s.samples) FILTER (WHERE s.target_average IS NOT NULL), 0) AS s_avg,
                    COALESCE(SUM(s.minutes_above_target), 0) AS above,
                    COALESCE(SUM(s.minutes_below_target), 0) AS below
             FROM app_daily_statistic s
             JOIN app_room r ON r.id = s.room_id
             WHERE r.property_id = :property
               AND s.day >= CAST(:from AS date) AND s.day < CAST(:until AS date)
             GROUP BY s.room_id',
            [
                'property' => (int) $property->getId(),
                'from' => $period->from->format('Y-m-d'),
                'until' => $period->until->format('Y-m-d'),
            ],
        );

        return $this->keyedByRoom($rows);
    }

    /**
     * Der genaue Weg: dieselbe Rechnung, die auch die nächtliche Verdichtung benutzt.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fromMeasurements(Property $property, AnalysisPeriod $period): array
    {
        $rows = $this->database->fetchAllAssociative(
            $this->window->sql(StatisticScope::Room).'
            SELECT s.subject AS room, s.samples, s.days, s.t_avg, s.t_min, s.t_max, s.t_med, s.s_avg,
                   COALESCE(t.above, 0) AS above, COALESCE(t.below, 0) AS below
            FROM summary s
            LEFT JOIN timed t ON t.subject = s.subject
            WHERE s.subject IS NOT NULL',
            [
                'property' => (int) $property->getId(),
                'zone' => $property->getTimezone(),
                'from' => $period->from->format('Y-m-d H:i:sP'),
                'until' => $period->until->format('Y-m-d H:i:sP'),
                'temperature' => MeasurementMetric::Temperature->value,
                'target' => MeasurementMetric::Target->value,
                'valve' => MeasurementMetric::Valve->value,
            ],
        );

        return $this->keyedByRoom($rows);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function keyedByRoom(array $rows): array
    {
        $keyed = [];

        foreach ($rows as $row) {
            $keyed[(int) $row['room']] = $row;
        }

        return $keyed;
    }

    private static function number(mixed $value): ?float
    {
        return null === $value ? null : (float) $value;
    }
}
