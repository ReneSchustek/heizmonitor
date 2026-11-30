<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Enum\MeasurementMetric;
use App\Enum\StatisticScope;
use App\ValueObject\PropertyDay;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Verdichtet Messwerte zu Tages- und Monatskennzahlen.
 *
 * Die Arbeit macht die Datenbank. Eine PHP-Schleife über Millionen Zeilen holte jede
 * einzelne über die Verbindung, um sie zu addieren; der Median verlangte zusätzlich, den
 * ganzen Tag im Speicher zu sortieren. Beides erledigt Postgres an Ort und Stelle.
 *
 * Der Lauf ist wiederholbar. Jede Zeile wird über ihren eindeutigen Schlüssel
 * geschrieben oder aktualisiert; zweimal derselbe Tag ergibt dasselbe Ergebnis und keine
 * zweite Zeile. Das ist die Voraussetzung dafür, einen Rechenfehler später zu beheben —
 * solange die Rohdaten noch da sind.
 *
 * Die Tagesgrenze folgt der Zeitzone des Objekts. In UTC gerechnet, schnitte ein
 * Tageswert im Sommer um zwei Uhr nachts ab und enthielte zwei Nächte halb.
 *
 * Die eigentliche Rechnung steht in `MeasurementWindow` und wird mit der Auswertung
 * geteilt: Zwei Fassungen derselben Rechnung liefen auseinander, und die Abweichung fiele
 * erst auf, wenn zwei Ansichten verschiedene Zahlen für denselben Zeitraum zeigten.
 */
final readonly class Aggregation
{
    /**
     * Die Fassung des Verfahrens. Sie steht an jedem Satz: Ändert sich eine Formel, sind
     * die alten Sätze als nach altem Verfahren gerechnet erkennbar.
     */
    public const string VERSION = 'v1';

    public function __construct(
        private Connection $database,
        private MeasurementWindow $window,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Verdichtet einen Tag — je Gerät und je Raum.
     *
     * Beide Ebenen in einem Zug. Bricht der Lauf zwischen ihnen ab — ein `SIGTERM`
     * beim Neustart genügt —, gälte der Tag über die Gerätewerte als verdichtet, obwohl
     * die Raumwerte fehlen. Der Löschlauf gäbe die Rohdaten dann frei, und die Raumwerte
     * wären nicht mehr zu bilden. Entweder der ganze Tag oder gar keiner.
     *
     * @return int wie viele Sätze entstanden oder aktualisiert wurden
     */
    public function daily(Property $property, \DateTimeImmutable $day): int
    {
        $bounds = PropertyDay::of($property, $day);

        return (int) $this->database->transactional(fn (): int => $this->write($this->dailySql(...), [
            'property' => (int) $property->getId(),
            'zone' => $property->getTimezone(),
            'from' => $bounds->from->format('Y-m-d H:i:sP'),
            'until' => $bounds->until->format('Y-m-d H:i:sP'),
            'day' => $day->format('Y-m-d'),
            'algorithm' => self::VERSION,
            'now' => $this->clock->now()->format('Y-m-d H:i:sP'),
            'temperature' => MeasurementMetric::Temperature->value,
            'target' => MeasurementMetric::Target->value,
            'valve' => MeasurementMetric::Valve->value,
        ]));
    }

    /**
     * Verdichtet einen Monat aus den Tageswerten.
     *
     * @return int wie viele Sätze entstanden oder aktualisiert wurden
     */
    public function monthly(Property $property, \DateTimeImmutable $month): int
    {
        $first = $month->modify('first day of this month');
        $next = $first->modify('+1 month');

        return (int) $this->database->transactional(fn (): int => $this->write($this->monthlySql(...), [
            'property' => (int) $property->getId(),
            'from' => $first->format('Y-m-d'),
            'until' => $next->format('Y-m-d'),
            'month' => $first->format('Y-m-d'),
            'algorithm' => self::VERSION,
            'now' => $this->clock->now()->format('Y-m-d H:i:sP'),
        ]));
    }

    /**
     * Schreibt beide Ebenen — je Gerät und je Zimmer — mit derselben Anweisung.
     *
     * @param callable(StatisticScope): string $sql        die Anweisung für eine Ebene
     * @param array<string, int|string>        $parameters
     *
     * @return int wie viele Sätze entstanden oder aktualisiert wurden
     */
    private function write(callable $sql, array $parameters): int
    {
        $written = 0;

        foreach (StatisticScope::cases() as $scope) {
            $written += (int) $this->database->executeStatement($sql($scope), $parameters);
        }

        return $written;
    }

    /**
     * Die Verdichtung eines Tages als eine Anweisung.
     *
     * Gerechnet wird im gemeinsamen Fenster (`MeasurementWindow`); hier steht nur, wohin
     * das Ergebnis geschrieben wird. `ON CONFLICT` trägt die Wiederholbarkeit: Ein zweiter
     * Lauf für denselben Tag aktualisiert die Zeile, statt eine zweite anzulegen.
     */
    private function dailySql(StatisticScope $scope): string
    {
        $columns = $scope->subjectColumn().', '.$scope->otherColumn();
        $conflict = \sprintf('(%s, day)', $scope->subjectColumn());

        return $this->window->sql($scope).<<<SQL

            INSERT INTO app_daily_statistic (
                day, {$columns}, samples, algorithm, computed_at,
                temperature_average, temperature_minimum, temperature_maximum, temperature_median,
                target_average, valve_average, minutes_above_target, minutes_below_target
            )
            SELECT CAST(:day AS date), s.subject, NULL, s.samples, :algorithm, CAST(:now AS timestamptz),
                   s.t_avg, s.t_min, s.t_max, s.t_med, s.s_avg, s.v_avg,
                   ROUND(COALESCE(t.above, 0)), ROUND(COALESCE(t.below, 0))
            FROM summary s
            LEFT JOIN timed t ON t.subject = s.subject
            WHERE s.subject IS NOT NULL
            ON CONFLICT {$conflict} DO UPDATE SET
                samples = EXCLUDED.samples,
                algorithm = EXCLUDED.algorithm,
                computed_at = EXCLUDED.computed_at,
                temperature_average = EXCLUDED.temperature_average,
                temperature_minimum = EXCLUDED.temperature_minimum,
                temperature_maximum = EXCLUDED.temperature_maximum,
                temperature_median = EXCLUDED.temperature_median,
                target_average = EXCLUDED.target_average,
                valve_average = EXCLUDED.valve_average,
                minutes_above_target = EXCLUDED.minutes_above_target,
                minutes_below_target = EXCLUDED.minutes_below_target
            SQL;
    }

    /**
     * Der Monat aus den Tagen.
     *
     * Gemittelt wird gewichtet: Ein Tag mit 288 Messpunkten wiegt schwerer als einer mit
     * zwölf. Ungewichtet zählte ein Tag mit einer Handvoll Werte so viel wie ein
     * vollständiger.
     */
    private function monthlySql(StatisticScope $scope): string
    {
        $subject = 'd.'.$scope->subjectColumn();
        $columns = $scope->subjectColumn().', '.$scope->otherColumn();
        $conflict = \sprintf('(%s, month)', $scope->subjectColumn());
        $link = StatisticScope::Device === $scope
            ? 'JOIN app_smart_home_device dev ON dev.id = d.device_id
               JOIN app_smart_home_connection c ON c.id = dev.connection_id AND c.property_id = :property'
            : 'JOIN app_room r ON r.id = d.room_id AND r.property_id = :property';

        return <<<SQL
            WITH daily AS (
                SELECT d.*
                FROM app_daily_statistic d
                {$link}
                WHERE d.day >= CAST(:from AS date) AND d.day < CAST(:until AS date)
                  AND {$subject} IS NOT NULL
            ),
            summary AS (
                SELECT {$subject} AS subject,
                       SUM(d.samples) AS samples,
                       COUNT(*) AS days,
                       SUM(d.temperature_average * d.samples) FILTER (WHERE d.temperature_average IS NOT NULL)
                           / NULLIF(SUM(d.samples) FILTER (WHERE d.temperature_average IS NOT NULL), 0) AS t_avg,
                       MIN(d.temperature_minimum) AS t_min,
                       MAX(d.temperature_maximum) AS t_max,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY d.temperature_median::double precision) AS t_med,
                       SUM(d.target_average * d.samples) FILTER (WHERE d.target_average IS NOT NULL)
                           / NULLIF(SUM(d.samples) FILTER (WHERE d.target_average IS NOT NULL), 0) AS s_avg,
                       SUM(d.valve_average * d.samples) FILTER (WHERE d.valve_average IS NOT NULL)
                           / NULLIF(SUM(d.samples) FILTER (WHERE d.valve_average IS NOT NULL), 0) AS v_avg,
                       SUM(d.minutes_above_target) AS above,
                       SUM(d.minutes_below_target) AS below
                FROM daily d
                GROUP BY {$subject}
            )
            INSERT INTO app_monthly_statistic (
                month, {$columns}, samples, days, algorithm, computed_at,
                temperature_average, temperature_minimum, temperature_maximum, temperature_median,
                target_average, valve_average, minutes_above_target, minutes_below_target
            )
            SELECT CAST(:month AS date), s.subject, NULL, s.samples, s.days, :algorithm, CAST(:now AS timestamptz),
                   s.t_avg, s.t_min, s.t_max, s.t_med, s.s_avg, s.v_avg, s.above, s.below
            FROM summary s
            ON CONFLICT {$conflict} DO UPDATE SET
                samples = EXCLUDED.samples,
                days = EXCLUDED.days,
                algorithm = EXCLUDED.algorithm,
                computed_at = EXCLUDED.computed_at,
                temperature_average = EXCLUDED.temperature_average,
                temperature_minimum = EXCLUDED.temperature_minimum,
                temperature_maximum = EXCLUDED.temperature_maximum,
                temperature_median = EXCLUDED.temperature_median,
                target_average = EXCLUDED.target_average,
                valve_average = EXCLUDED.valve_average,
                minutes_above_target = EXCLUDED.minutes_above_target,
                minutes_below_target = EXCLUDED.minutes_below_target
            SQL;
    }
}
