<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\StatisticScope;
use App\Enum\TemperatureSource;

/**
 * Die Kennzahlen eines Zeitfensters aus den Rohdaten — als Anweisung, nicht als Ergebnis.
 *
 * Eine Rechnung, zwei Verwendungen. Die nächtliche Verdichtung schreibt damit ihre
 * Tageswerte, die Auswertung rechnet damit über einen Zeitraum mit angebrochenen Tagen.
 * Zwei Fassungen derselben Rechnung liefen nach der ersten Änderung auseinander — und die
 * Abweichung fiele erst auf, wenn zwei Ansichten verschiedene Zahlen für denselben
 * Zeitraum zeigten.
 *
 * Der Aufbau in Schritten: `points` schneidet das Fenster heraus und hängt jedem Messwert
 * den Raum an, der damals galt. `paired` stellt Ist und Soll desselben Augenblicks
 * nebeneinander. `spans` misst, wie lange ein Zustand angehalten hat — über den Abstand
 * zum nächsten Messpunkt, nicht über eine angenommene Taktzeit. Der letzte Punkt eines
 * Fensters hat keinen Nachfolger und zählt nicht mit; das ist ehrlicher, als seine Dauer
 * zu raten.
 *
 * Die Temperatur eines Raums kommt aus dem besten Rang, der im Fenster gemessen hat
 * (`TemperatureSource`); Sollwert, Ventil und die Zeit über und unter Soll bleiben beim Gerät,
 * das sie meldet.
 *
 * Erwartete Parameter: `property`, `zone`, `from`, `until`, `temperature`, `target`, `valve`.
 */
final readonly class MeasurementWindow
{
    public function sql(StatisticScope $scope): string
    {
        $subject = 'p.'.$scope->subjectColumn();
        // Ein Messwert ohne Zimmer gehört in keine Zimmerkennzahl. Beim Gerät stellt sich
        // die Frage nicht: Ohne Gerät gibt es keinen Messwert.
        $onlyAssigned = StatisticScope::Room === $scope ? 'WHERE p.room_id IS NOT NULL' : '';
        $rank = TemperatureSource::rankOf('d');
        $unused = TemperatureSource::Unused->value;
        // Beim Gerät zählt jeder seiner Werte, beim Raum nur der beste Rang.
        $counted = StatisticScope::Room === $scope ? 'p.metric = :temperature AND p.source = b.source' : 'p.metric = :temperature';

        return <<<SQL
            WITH points AS (
                SELECT m.device_id, a.room_id, m.metric, m.value, m.measured_at, {$rank} AS source
                FROM app_measurement m
                JOIN app_smart_home_device d ON d.id = m.device_id
                JOIN app_smart_home_connection c ON c.id = d.connection_id AND c.property_id = :property
                LEFT JOIN app_device_room_assignment a
                    ON a.device_id = m.device_id
                    AND a.valid_from <= m.measured_at
                    AND (a.valid_until IS NULL OR a.valid_until > m.measured_at)
                WHERE m.measured_at >= CAST(:from AS timestamptz) AND m.measured_at < CAST(:until AS timestamptz)
            ),
            best AS (
                SELECT room_id, MIN(source) AS source
                FROM points
                WHERE metric = :temperature AND room_id IS NOT NULL AND source <> {$unused}
                GROUP BY room_id
            ),
            paired AS (
                SELECT t.device_id, t.room_id, t.measured_at, t.value AS actual, s.value AS target
                FROM points t
                JOIN points s ON s.device_id = t.device_id AND s.measured_at = t.measured_at AND s.metric = :target
                WHERE t.metric = :temperature
            ),
            spans AS (
                SELECT device_id, room_id, actual, target,
                       EXTRACT(EPOCH FROM (
                           LEAD(measured_at) OVER (PARTITION BY device_id ORDER BY measured_at) - measured_at
                       )) / 60 AS minutes
                FROM paired
            ),
            against_target AS (
                SELECT p.device_id, p.room_id,
                       COALESCE(SUM(minutes) FILTER (WHERE actual > target), 0) AS above,
                       COALESCE(SUM(minutes) FILTER (WHERE actual < target), 0) AS below
                FROM spans p
                GROUP BY p.device_id, p.room_id
            ),
            summary AS (
                SELECT {$subject} AS subject,
                       COUNT(*) AS samples,
                       COUNT(DISTINCT date_trunc('day', p.measured_at AT TIME ZONE :zone)) AS days,
                       AVG(p.value) FILTER (WHERE {$counted}) AS t_avg,
                       MIN(p.value) FILTER (WHERE {$counted}) AS t_min,
                       MAX(p.value) FILTER (WHERE {$counted}) AS t_max,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY p.value::double precision)
                           FILTER (WHERE {$counted}) AS t_med,
                       AVG(p.value) FILTER (WHERE p.metric = :target) AS s_avg,
                       AVG(p.value) FILTER (WHERE p.metric = :valve) AS v_avg
                FROM points p
                LEFT JOIN best b ON b.room_id = p.room_id
                {$onlyAssigned}
                GROUP BY {$subject}
            ),
            timed AS (
                SELECT {$subject} AS subject, SUM(p.above) AS above, SUM(p.below) AS below
                FROM against_target p
                {$onlyAssigned}
                GROUP BY {$subject}
            )
            SQL;
    }
}
