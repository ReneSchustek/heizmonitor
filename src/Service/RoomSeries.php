<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Room;
use App\Entity\WeatherMeasurement;
use App\Enum\ChartResolution;
use App\Enum\MeasurementMetric;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\HeatingIntervalRepository;
use App\Repository\WeatherMeasurementRepository;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\ChartPoint;
use App\ValueObject\ChartSeries;
use App\ValueObject\DatabaseMoment;
use App\ValueObject\RoomChart;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Der Verlauf eines Raums: Ist, Soll und Heizintervalle.
 *
 * Eine Abfrage je Datenreihe, keine je Punkt. Ein Jahr in Fünf-Minuten-Schritten wären
 * hunderttausend Zeilen; sie einzeln zu holen wäre hunderttausend Runden zur Datenbank.
 *
 * Die Auflösung folgt dem Zeitraum — Messpunkte bis zu einem Tag, stündliche Mittel bis
 * zu einer Woche, danach Tageswerte aus der Verdichtung. Welche es war, steht an der
 * Zeichnung.
 *
 * Lücken bleiben Lücken. Übersteigt der Abstand zweier Punkte das Erwartbare, endet der
 * Abschnitt und ein neuer beginnt. Eine durchgezogene Linie über acht fehlende Stunden
 * behauptet Messwerte, die es nicht gibt.
 *
 * Die Außentemperatur läuft auf derselben Achse mit, sofern Wetterdaten vorliegen. Zwei
 * Skalen nebeneinander ließen jede Kurve gleich hoch aussehen; auf einer Achse ist der
 * Abstand zwischen drinnen und draußen genau das, was man sehen will.
 */
final readonly class RoomSeries
{
    /** Etwas Luft über und unter den Werten, damit die Linie nicht am Rand klebt. */
    private const float PADDING = 0.5;

    public function __construct(
        private Connection $database,
        private HeatingIntervalRepository $intervals,
        private ControlCommandGroupRepository $actions,
        private WeatherMeasurementRepository $weather,
    ) {
    }

    public function of(Room $room, AnalysisPeriod $period): RoomChart
    {
        $resolution = ChartResolution::forSeconds($period->seconds());
        $rows = ChartResolution::Daily === $resolution
            ? $this->daily($room, $period)
            : $this->measured($room, $period, $resolution);

        // Die Außentemperatur teilt sich die Achse mit den Innenwerten: 21 Grad drinnen gegen
        // 4 Grad draußen soll als Abstand sichtbar sein, ohne zweite Skala.
        $rows = [...$rows, ...$this->outside($room, $period)];

        [$lowest, $highest] = $this->bounds($rows);

        return new RoomChart(
            $period,
            $resolution,
            $this->series($rows, $period, $resolution, $lowest, $highest),
            $this->intervals->findForRoomBetween($room, $period->from, $period->until),
            $lowest,
            $highest,
            // Die Steueraktionen des Zeitraums: Sie erklären einen Sprung in der Kurve,
            // ohne dass jemand im Verlauf nachschlagen muss.
            $this->actions->findForRoomBetween($room, $period->from, $period->until),
        );
    }

    /**
     * Die Außentemperatur des Zeitraums als eigene Reihe.
     *
     * Ohne Wetterdaten bleibt sie leer. Kein Ersatzwert und keine Herleitung aus den
     * Innentemperaturen: Die messen die Wirkung des Heizens und nicht das Wetter draußen.
     *
     * @return list<array{name: string, metric: string, moment: \DateTimeImmutable, value: float, device?: string}>
     */
    private function outside(Room $room, AnalysisPeriod $period): array
    {
        $days = $this->weather->findBetween($room->getProperty(), $period->from, $period->until);

        return array_map(static fn (WeatherMeasurement $day): array => [
            // Die Quelle als Name: Eine Außentemperatur ist nur so belastbar wie die
            // Angabe, woher sie kommt.
            'name' => $day->getSource(),
            'metric' => 'outside',
            // Mittags: Ein Tageswert gehört in die Mitte seines Tages und nicht an seinen
            // Anfang, sonst läuft die Linie der Innentemperatur um Stunden voraus.
            'moment' => $day->getDay()->setTime(12, 0),
            'value' => $day->getMean(),
        ], $days);
    }

    /**
     * @param list<array{name: string, metric: string, moment: \DateTimeImmutable, value: float, device?: string}> $rows
     *
     * @return array{?float, ?float}
     */
    private function bounds(array $rows): array
    {
        if ([] === $rows) {
            return [null, null];
        }

        $values = array_map(static fn (array $row): float => $row['value'], $rows);

        return [floor(min($values)) - self::PADDING, ceil(max($values)) + self::PADDING];
    }

    /**
     * @param list<array{name: string, metric: string, moment: \DateTimeImmutable, value: float, device?: string}> $rows
     *
     * @return list<ChartSeries>
     */
    private function series(array $rows, AnalysisPeriod $period, ChartResolution $resolution, ?float $lowest, ?float $highest): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            // Nach der Gerätekennung: Zwei gleichnamige Geräte sind zwei Linien, kein Mittel.
            $grouped[$row['metric'].'|'.($row['device'] ?? '').'|'.$row['name']][] = $row;
        }

        $series = [];
        $number = 0;

        foreach ($grouped as $key => $entries) {
            [$metric, , $name] = explode('|', $key, 3);
            $threshold = $resolution->gapSecondsFor(array_map(
                static fn (array $entry): int => $entry['moment']->getTimestamp(),
                $entries,
            ));

            $series[] = new ChartSeries(
                $name,
                $metric,
                ++$number,
                $this->segments($entries, $period, $threshold, $lowest, $highest),
                MeasurementMetric::tryFrom($metric)?->holdsValue() ?? false,
                $threshold / max(1, $period->seconds()) * RoomChart::WIDTH,
            );
        }

        return $series;
    }

    /**
     * Zerlegt eine Reihe in zusammenhängende Abschnitte — getrennt an jeder Datenlücke.
     *
     * @param list<array{name: string, metric: string, moment: \DateTimeImmutable, value: float, device?: string}> $entries
     *
     * @return list<list<ChartPoint>>
     */
    private function segments(array $entries, AnalysisPeriod $period, int $threshold, ?float $lowest, ?float $highest): array
    {
        $segments = [];
        $current = [];
        $previous = null;

        foreach ($entries as $entry) {
            if (null !== $previous && $entry['moment']->getTimestamp() - $previous > $threshold) {
                $segments[] = $current;
                $current = [];
            }

            $current[] = new ChartPoint(
                $entry['moment'],
                $entry['value'],
                $this->x($entry['moment'], $period),
                $this->y($entry['value'], $lowest, $highest),
            );

            $previous = $entry['moment']->getTimestamp();
        }

        if ([] !== $current) {
            $segments[] = $current;
        }

        return $segments;
    }

    private function x(\DateTimeImmutable $moment, AnalysisPeriod $period): float
    {
        $seconds = max(1, $period->seconds());

        return ($moment->getTimestamp() - $period->from->getTimestamp()) / $seconds * RoomChart::WIDTH;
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
     * Messpunkte oder stündliche Mittel — je Gerät eine Reihe.
     *
     * @return list<array{name: string, metric: string, moment: \DateTimeImmutable, value: float, device?: string}>
     */
    private function measured(Room $room, AnalysisPeriod $period, ChartResolution $resolution): array
    {
        $moment = ChartResolution::Hourly === $resolution
            ? "date_trunc('hour', m.measured_at)"
            : 'm.measured_at';

        $rows = $this->database->fetchAllAssociative(
            \sprintf(
                'SELECT d.id AS device, d.name AS name, m.metric AS metric, %1$s AS moment, AVG(m.value) AS value
                 FROM app_measurement m
                 JOIN app_smart_home_device d ON d.id = m.device_id
                 JOIN app_device_room_assignment a
                     ON a.device_id = m.device_id
                     AND a.valid_from <= m.measured_at
                     AND (a.valid_until IS NULL OR a.valid_until > m.measured_at)
                 WHERE a.room_id = :room
                   AND m.metric IN (:metrics)
                   AND m.measured_at >= CAST(:from AS timestamptz)
                   AND m.measured_at < CAST(:until AS timestamptz)
                 GROUP BY d.id, d.name, m.metric, %1$s
                 ORDER BY m.metric, d.name, d.id, moment',
                $moment,
            ),
            [
                'room' => (int) $room->getId(),
                'metrics' => [MeasurementMetric::Temperature->value, MeasurementMetric::Target->value],
                'from' => $period->from->format('Y-m-d H:i:sP'),
                'until' => $period->until->format('Y-m-d H:i:sP'),
            ],
            ['metrics' => ArrayParameterType::STRING],
        );

        return $this->rows($rows);
    }

    /**
     * Tageswerte aus der Verdichtung.
     *
     * Sie stehen je Raum und nicht je Gerät: Der Tageswert fasst zusammen, was die Geräte
     * des Raums gemeldet haben. Bei einem langen Zeitraum ist das die richtige Auskunft —
     * und die einzige, die nach dem Ablauf der Rohdatenfrist noch da ist.
     *
     * @return list<array{name: string, metric: string, moment: \DateTimeImmutable, value: float, device?: string}>
     */
    private function daily(Room $room, AnalysisPeriod $period): array
    {
        $rows = $this->database->fetchAllAssociative(
            'SELECT s.day AS moment, s.temperature_average AS temperature, s.target_average AS target
             FROM app_daily_statistic s
             WHERE s.room_id = :room
               AND s.day >= CAST(:from AS date) AND s.day < CAST(:until AS date)
             ORDER BY s.day',
            [
                'room' => (int) $room->getId(),
                'from' => $period->from->format('Y-m-d'),
                'until' => $period->until->format('Y-m-d'),
            ],
        );

        $series = [];

        foreach ($rows as $row) {
            // Mittags, wie die Außentemperatur: Der Tageswert gehört in die Mitte seines Tages.
            $moment = DatabaseMoment::orNull($row['moment'])?->setTime(12, 0);

            if (null === $moment) {
                continue;
            }

            foreach ([MeasurementMetric::Temperature->value => 'temperature', MeasurementMetric::Target->value => 'target'] as $metric => $column) {
                if (null !== $row[$column]) {
                    $series[] = [
                        'name' => $room->getName(),
                        'metric' => (string) $metric,
                        'moment' => $moment,
                        'value' => (float) $row[$column],
                    ];
                }
            }
        }

        // Nach Metrik geordnet, damit jede Reihe zusammenhängt.
        usort($series, static fn (array $left, array $right): int => [$left['metric'], $left['moment']] <=> [$right['metric'], $right['moment']]);

        return $series;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array{name: string, metric: string, moment: \DateTimeImmutable, value: float, device?: string}>
     */
    private function rows(array $rows): array
    {
        $series = [];

        foreach ($rows as $row) {
            $moment = DatabaseMoment::orNull($row['moment']);

            if (null !== $moment) {
                $series[] = [
                    'device' => (string) $row['device'],
                    'name' => (string) $row['name'],
                    'metric' => (string) $row['metric'],
                    'moment' => $moment,
                    'value' => (float) $row['value'],
                ];
            }
        }

        return $series;
    }
}
