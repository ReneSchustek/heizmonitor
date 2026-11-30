<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Room;
use App\ValueObject\SimulationPoint;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Stützpunkte der Simulation: je Raum und Tag Sollwert, Heizgradtage und Heizdauer.
 *
 * Drei Reihen treffen sich hier und nirgends sonst. Der Sollwert steht in den
 * Tageskennzahlen, die Heizgradtage in der Wetterreihe, die Heizdauer in den erkannten
 * Intervallen. Sie in der Anzeige zusammenzuführen hieße, dieselbe Verknüpfung ein zweites
 * Mal zu schreiben — und irgendwann ein zweites Ergebnis zu bekommen.
 *
 * Gerechnet wird in der Datenbank. Zwei Jahre Intervalle über die Verbindung zu holen,
 * um sie in PHP nach Tagen zu sortieren, wären zehntausende Zeilen für eine Zahl je Tag.
 *
 * Der Tag ist der Tag am Ort und nicht in UTC. Die Tagesgrenze entsteht ausdrücklich aus
 * einem `timestamp`, der in die Zeitzone gehoben wird: PostgreSQL löst `datum AT TIME ZONE`
 * sonst über `timestamptz` auf, und dann liegt jede Grenze um den Zeitzonenversatz daneben —
 * eine Heizstunde zählte zum falschen Tag und damit zum falschen Sollwert.
 *
 * Ein Tag über der Heizgrenze fällt heraus. Ohne Heizbedarf sagt die Heizdauer nichts
 * über den gesuchten Zusammenhang, und geteilt würde durch null.
 *
 * Die Tageskennzahlen überleben die Rohdaten. Deshalb reicht die Grundlage über die
 * Aufbewahrungsfrist der Messwerte hinaus zurück.
 */
final readonly class SimulationPoints
{
    public function __construct(
        private Connection $database,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Die Stützpunkte je Raumkennung, chronologisch.
     *
     * @param list<Room> $rooms
     *
     * @return array<int, list<SimulationPoint>>
     */
    public function forRooms(array $rooms, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        if ([] === $rooms) {
            return [];
        }

        $zone = $rooms[0]->getProperty()->getTimezone();
        $rows = $this->database->fetchAllAssociative(
            'SELECT s.room_id AS room,
                    w.day AS day,
                    w.degree_days AS degree_days,
                    s.target_average AS target,
                    COALESCE(SUM(GREATEST(0, EXTRACT(EPOCH FROM (
                        LEAST(COALESCE(i.ended_at, CAST(:now AS timestamptz)), CAST(w.day + 1 AS timestamp) AT TIME ZONE :zone)
                        - GREATEST(i.started_at, CAST(w.day AS timestamp) AT TIME ZONE :zone)
                    )))), 0) AS seconds
             FROM app_daily_statistic s
             JOIN app_room r ON r.id = s.room_id
             JOIN app_weather_measurement w ON w.day = s.day AND w.property_id = r.property_id
             LEFT JOIN app_heating_interval i
                    ON i.room_id = s.room_id
                   AND i.started_at < CAST(w.day + 1 AS timestamp) AT TIME ZONE :zone
                   AND (i.ended_at IS NULL OR i.ended_at > CAST(w.day AS timestamp) AT TIME ZONE :zone)
             WHERE s.room_id IN (:rooms)
               AND s.day >= CAST(:from AS date)
               AND s.day < CAST(:until AS date)
               AND s.target_average IS NOT NULL
               AND w.degree_days > 0
             GROUP BY s.room_id, w.day, w.degree_days, s.target_average
             ORDER BY s.room_id, w.day',
            [
                'rooms' => array_map(static fn (Room $room): int => (int) $room->getId(), $rooms),
                'zone' => $zone,
                'now' => $this->clock->now()->format('Y-m-d H:i:sP'),
                'from' => $from->format('Y-m-d'),
                'until' => $until->format('Y-m-d'),
            ],
            ['rooms' => ArrayParameterType::INTEGER],
        );

        $points = [];

        foreach ($rows as $row) {
            // Der Tag trägt die Zeitzone des Objekts: Ohne sie erschiene er in der Zeitzone
            // des Servers und damit unter Umständen als der Vortag.
            $midnight = (string) $row['day'].' 00:00:00';
            $day = new \DateTimeImmutable($midnight, new \DateTimeZone($zone));
            $points[(int) $row['room']][] = new SimulationPoint(
                $day,
                (float) $row['target'],
                (float) $row['degree_days'],
                (int) round((float) $row['seconds']),
            );
        }

        return $points;
    }

    /**
     * Der zuletzt gemessene Sollwert je Raumkennung — der Ausgangswert der Simulation.
     *
     * Aus der Messreihe und nicht vom Gerät. Ein frisch gelesener Wert wäre der Stand
     * einer Minute; simuliert wird gegen den Sollwert, unter dem dieser Raum tatsächlich
     * gelaufen ist. Und eine nicht erreichbare Anlage machte aus einer Auswertung eine
     * Fehlermeldung.
     *
     * @param list<Room> $rooms
     *
     * @return array<int, float>
     */
    public function latestTargets(array $rooms): array
    {
        if ([] === $rooms) {
            return [];
        }

        $rows = $this->database->fetchAllAssociative(
            'SELECT DISTINCT ON (s.room_id) s.room_id AS room, s.target_average AS target
             FROM app_daily_statistic s
             WHERE s.room_id IN (:rooms)
               AND s.target_average IS NOT NULL
             ORDER BY s.room_id, s.day DESC',
            ['rooms' => array_map(static fn (Room $room): int => (int) $room->getId(), $rooms)],
            ['rooms' => ArrayParameterType::INTEGER],
        );

        $targets = [];

        foreach ($rows as $row) {
            $targets[(int) $row['room']] = (float) $row['target'];
        }

        return $targets;
    }
}
