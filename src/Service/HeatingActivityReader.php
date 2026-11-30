<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\ValueObject\IntervalSummary;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Was die Heizintervalle je Raum über einen Zeitraum hergeben.
 *
 * Die eine Stelle, an der Heizaktivität aus Intervallen entsteht. Die Temperaturanalyse
 * liest hier ihre Heizdauer, die Gegenüberstellung zusätzlich Ventilöffnung und
 * Verfahrensfassung. Zwei Abfragen ergäben zwei Heizdauern, die sich irgendwann
 * unterscheiden — und niemand könnte sagen, welche gilt.
 *
 * Gezählt wird die Zeit, in der im Raum geheizt wurde. `range_agg` legt gleichzeitige
 * Intervalle mehrerer Geräte zusammen, bevor ihre Dauer addiert wird.
 *
 * Ein Intervall über die Grenze zählt nur mit seinem Anteil. Ein noch laufendes reicht
 * bis jetzt und nicht bis zum Ende des Zeitraums: Was noch nicht geschehen ist, wird nicht
 * mitgezählt.
 *
 * Die Ventilöffnung wird nach Dauer gewichtet. Ein zehnstündiges Intervall bei 80 %
 * wiegt schwerer als ein zehnminütiges bei 20 %; ungewichtet zählte der kurze Ausschlag so
 * viel wie der lange Betrieb.
 *
 * Gerechnet wird in der Datenbank. Eine Schleife über ein Jahr Intervalle holte die
 * Zeilen über die Verbindung, um sie zu addieren.
 */
final readonly class HeatingActivityReader
{
    public function __construct(
        private Connection $database,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Je Raum eine Zusammenfassung, für die Räume, in denen etwas geheizt wurde.
     *
     * @return array<int, IntervalSummary>
     */
    public function between(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $rows = $this->database->fetchAllAssociative(
            'WITH clipped AS (
                 SELECT i.room_id AS room,
                        i.valve_average,
                        i.algorithm,
                        tstzrange(
                            GREATEST(i.started_at, CAST(:from AS timestamptz)),
                            GREATEST(
                                i.started_at,
                                CAST(:from AS timestamptz),
                                LEAST(COALESCE(i.ended_at, CAST(:now AS timestamptz)), CAST(:until AS timestamptz))
                            )
                        ) AS span
                 FROM app_heating_interval i
                 JOIN app_room r ON r.id = i.room_id
                 WHERE r.property_id = :property
                   AND i.started_at < CAST(:until AS timestamptz)
                   AND (i.ended_at IS NULL OR i.ended_at > CAST(:from AS timestamptz))
             ),
             merged AS (
                 SELECT room, unnest(range_agg(span)) AS span FROM clipped GROUP BY room
             ),
             heated AS (
                 SELECT room, SUM(EXTRACT(EPOCH FROM (upper(span) - lower(span)))) AS seconds
                 FROM merged GROUP BY room
             ),
             described AS (
                 SELECT room,
                        SUM(valve_average * EXTRACT(EPOCH FROM (upper(span) - lower(span))))
                            FILTER (WHERE valve_average IS NOT NULL)
                            / NULLIF(SUM(EXTRACT(EPOCH FROM (upper(span) - lower(span))))
                            FILTER (WHERE valve_average IS NOT NULL), 0) AS valve,
                        ARRAY_AGG(DISTINCT algorithm) AS algorithms
                 FROM clipped GROUP BY room
             )
             SELECT d.room, COALESCE(h.seconds, 0) AS seconds, d.valve, d.algorithms
             FROM described d
             LEFT JOIN heated h ON h.room = d.room',
            [
                'property' => (int) $property->getId(),
                'now' => $this->clock->now()->format('Y-m-d H:i:sP'),
                'from' => $from->format('Y-m-d H:i:sP'),
                'until' => $until->format('Y-m-d H:i:sP'),
            ],
        );

        $summaries = [];

        foreach ($rows as $row) {
            $summaries[(int) $row['room']] = new IntervalSummary(
                (int) round((float) $row['seconds']),
                null === $row['valve'] ? null : (float) $row['valve'],
                $this->algorithms($row['algorithms']),
            );
        }

        return $summaries;
    }

    /**
     * Je Raum die Heizdauer eines jeden Tages, in Sekunden.
     *
     * Ein Intervall über Mitternacht zählt zu beiden Tagen mit seinem Anteil. Wer es
     * dem Starttag zuschlüge, verbuchte eine durchgeheizte Nacht auf den Vorabend — und
     * fände am nächsten Morgen einen Tag ohne Heizung.
     *
     * Die Tage sind die des Objekts, nicht die von UTC. In Berlin begänne der Tag sonst
     * im Sommer um zwei Uhr nachts, und jede Tagesbilanz schnitte die Nacht mitten durch.
     *
     * @return array<int, array<string, int>> Raum → Tag (Y-m-d) → Sekunden
     */
    public function perDay(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $rows = $this->database->fetchAllAssociative(
            "WITH clipped AS (
                 SELECT i.room_id AS room,
                        d.day,
                        tstzrange(
                            GREATEST(i.started_at, CAST(:from AS timestamptz), d.day AT TIME ZONE :zone),
                            GREATEST(
                                i.started_at,
                                CAST(:from AS timestamptz),
                                d.day AT TIME ZONE :zone,
                                LEAST(
                                    COALESCE(i.ended_at, CAST(:now AS timestamptz)),
                                    CAST(:until AS timestamptz),
                                    (d.day + INTERVAL '1 day') AT TIME ZONE :zone
                                )
                            )
                        ) AS span
                 FROM app_heating_interval i
                 JOIN app_room r ON r.id = i.room_id
                 CROSS JOIN LATERAL generate_series(
                     date_trunc('day', GREATEST(i.started_at, CAST(:from AS timestamptz)) AT TIME ZONE :zone),
                     date_trunc('day', LEAST(
                         COALESCE(i.ended_at, CAST(:now AS timestamptz)),
                         CAST(:until AS timestamptz)
                     ) AT TIME ZONE :zone),
                     INTERVAL '1 day'
                 ) AS d(day)
                 WHERE r.property_id = :property
                   AND i.started_at < CAST(:until AS timestamptz)
                   AND (i.ended_at IS NULL OR i.ended_at > CAST(:from AS timestamptz))
             ),
             merged AS (
                 SELECT room, day, unnest(range_agg(span)) AS span FROM clipped GROUP BY room, day
             )
             SELECT c.room,
                    to_char(c.day, 'YYYY-MM-DD') AS day,
                    COALESCE((
                        SELECT SUM(EXTRACT(EPOCH FROM (upper(m.span) - lower(m.span))))
                        FROM merged m WHERE m.room = c.room AND m.day = c.day
                    ), 0) AS seconds
             FROM (SELECT DISTINCT room, day FROM clipped) c",
            [
                'property' => (int) $property->getId(),
                'zone' => $property->getTimezone(),
                'now' => $this->clock->now()->format('Y-m-d H:i:sP'),
                'from' => $from->format('Y-m-d H:i:sP'),
                'until' => $until->format('Y-m-d H:i:sP'),
            ],
        );

        $days = [];

        foreach ($rows as $row) {
            $days[(int) $row['room']][(string) $row['day']] = (int) round((float) $row['seconds']);
        }

        return $days;
    }

    /**
     * Die Fassungen der Erkennung, wie PostgreSQL sie als Feld zurückgibt.
     *
     * @return list<string>
     */
    private function algorithms(mixed $value): array
    {
        if (!\is_string($value)) {
            return [];
        }

        $names = array_values(array_filter(explode(',', trim($value, '{}'))));
        sort($names);

        return array_map(static fn (string $name): string => trim($name, '"'), $names);
    }
}
