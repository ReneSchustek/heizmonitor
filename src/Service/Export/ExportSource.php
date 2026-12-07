<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Enum\ExportSubject;
use App\ValueObject\ExportRequest;
use Doctrine\DBAL\Connection;

/**
 * Woher die Zeilen eines Exports kommen.
 *
 * Gelesen wird im Strom, nicht in den Arbeitsspeicher. Zwei Jahre Messwerte sind
 * Millionen Zeilen; sie erst zu sammeln und dann zu schreiben, hieße den ganzen Export im
 * Speicher zu halten. `iterateAssociative()` gibt Zeile für Zeile heraus, und der Schreiber
 * gibt sie Zeile für Zeile weiter.
 *
 * Flach und nicht verschachtelt. Eine Tabellenkalkulation kennt keine Unterobjekte; was
 * hier herauskommt, ist eine Zeile mit Spalten — für JSON genauso wie für CSV.
 *
 * Der Schlüssel einer Spalte ist englisch, ihre Überschrift deutsch. Der Schlüssel ist
 * Code und wandert durch JSON zu fremden Programmen; die Überschrift liest ein Mensch in
 * seiner Tabellenkalkulation.
 *
 * Zeilen mit Messwerten, Kennzahlen und Beträgen tragen Herkunft und Prognosekennzeichen als
 * eigene Spalten. Eine Fußnote täte es nicht: In einer Tabellenkalkulation gibt es keine
 * Fußzeile, auf die sich jemand berufen könnte, und ein hochgerechneter Wert ohne
 * Kennzeichnung gälte als gemessen.
 *
 * Heizaktivität und Verbrauch bleiben getrennt. Keine Abfrage hier bringt
 * beides in dieselbe Zeile.
 */
final readonly class ExportSource
{
    public function __construct(
        private Connection $database,
    ) {
    }

    /**
     * Die Spalten des Gegenstands: Schlüssel und Überschrift, in der Reihenfolge der Ausgabe.
     *
     * @return array<string, string>
     */
    public function header(ExportSubject $subject): array
    {
        return match ($subject) {
            ExportSubject::Measurements => [
                'id' => 'Kennung',
                'measuredAt' => 'Gemessen am',
                'device' => 'Gerät',
                'room' => 'Raum',
                'metric' => 'Messgröße',
                'value' => 'Wert',
                'unit' => 'Einheit',
                'origin' => 'Herkunft',
                'forecast' => 'Prognose',
            ],
            ExportSubject::Statistics => [
                'day' => 'Tag',
                'room' => 'Raum',
                'device' => 'Gerät',
                'samples' => 'Messpunkte',
                'temperatureAverage' => 'Temperatur Mittel',
                'temperatureMinimum' => 'Temperatur Minimum',
                'temperatureMaximum' => 'Temperatur Maximum',
                'targetAverage' => 'Sollwert Mittel',
                'valveAverage' => 'Ventil Mittel',
                'minutesAboveTarget' => 'Minuten über Soll',
                'minutesBelowTarget' => 'Minuten unter Soll',
                'algorithm' => 'Verfahren',
                'origin' => 'Herkunft',
                'forecast' => 'Prognose',
            ],
            ExportSubject::HeatingIntervals => [
                'id' => 'Kennung',
                'startedAt' => 'Beginn',
                'endedAt' => 'Ende',
                'seconds' => 'Sekunden',
                'room' => 'Raum',
                'device' => 'Gerät',
                'stage' => 'Erkannt über',
                'targetAverage' => 'Sollwert Mittel',
                'valveAverage' => 'Ventil Mittel',
                'interrupted' => 'Unterbrochen',
                'algorithm' => 'Verfahren',
                'origin' => 'Herkunft',
                'forecast' => 'Prognose',
            ],
            ExportSubject::ControlHistory => [
                'id' => 'Kennung',
                'createdAt' => 'Angelegt am',
                'operation' => 'Vorgang',
                'reason' => 'Anlass',
                'state' => 'Zustand',
                'device' => 'Gerät',
                'commandState' => 'Zustand des Befehls',
                'parameters' => 'Werte',
                'problem' => 'Problem',
            ],
            ExportSubject::Readings => [
                'id' => 'Kennung',
                'period' => 'Abrechnungsperiode',
                'device' => 'Erfassungsgerät',
                'room' => 'Raum',
                'consumption' => 'Verbrauch',
                'startValue' => 'Anfangsstand',
                'endValue' => 'Endstand',
                'recordedOn' => 'Stichtag',
                'estimated' => 'Geschätzt',
                'tenantChange' => 'Nutzerwechsel',
                'origin' => 'Herkunft',
                'forecast' => 'Prognose',
            ],
            ExportSubject::Costs => [
                'id' => 'Kennung',
                'period' => 'Abrechnungsperiode',
                'kind' => 'Kostenart',
                'name' => 'Bezeichnung',
                'amount' => 'Betrag',
                'currency' => 'Währung',
                'origin' => 'Herkunft',
                'forecast' => 'Prognose',
            ],
            ExportSubject::Anomalies => [
                'id' => 'Kennung',
                'kind' => 'Art',
                'severity' => 'Schwere',
                'state' => 'Zustand',
                'room' => 'Raum',
                'device' => 'Gerät',
                'startedAt' => 'Beginn',
                'lastSeenAt' => 'Zuletzt gesehen',
                'endedAt' => 'Ende',
                'observation' => 'Beobachtung',
                'coverage' => 'Abdeckung',
            ],
        };
    }

    /**
     * Die Zeilen des Exports, eine nach der anderen.
     *
     * @return iterable<array<string, mixed>>
     */
    public function rows(ExportRequest $request): iterable
    {
        [$sql, $parameters] = $this->queryFor($request);

        foreach ($this->database->iterateAssociative($sql, $parameters) as $row) {
            yield $this->clean($row);
        }
    }

    /**
     * Wie viele Zeilen es werden — für die Meldung am Ende des Laufs.
     */
    public function count(ExportRequest $request): int
    {
        [$sql, $parameters] = $this->queryFor($request);

        return (int) $this->database->fetchOne('SELECT COUNT(*) FROM ('.$sql.') AS zeilen', $parameters);
    }

    /**
     * Abfrage und Werte für einen Gegenstand.
     *
     * @return array{string, array<string, mixed>}
     */
    private function queryFor(ExportRequest $request): array
    {
        $parameters = ['property' => $request->property];
        $where = [];

        $sql = match ($request->subject) {
            ExportSubject::Measurements => $this->measurements($request, $parameters, $where),
            ExportSubject::Statistics => $this->statistics($request, $parameters, $where),
            ExportSubject::HeatingIntervals => $this->heatingIntervals($request, $parameters, $where),
            ExportSubject::ControlHistory => $this->controlHistory($request, $parameters, $where),
            ExportSubject::Readings => $this->readings($request, $parameters, $where),
            ExportSubject::Costs => $this->costs($request, $parameters, $where),
            ExportSubject::Anomalies => $this->anomalies($request, $parameters, $where),
        };

        return [$sql.([] === $where ? '' : ' AND '.implode(' AND ', $where)).' ORDER BY 1', $parameters];
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function measurements(ExportRequest $request, array &$parameters, array &$where): string
    {
        $this->between($request, $parameters, $where, 'm.measured_at');
        $this->restrict($parameters, $where, 'a.room_id', $request->room);
        $this->restrict($parameters, $where, 'd.id', $request->device);

        return 'SELECT m.id, m.measured_at AS "measuredAt", d.name AS device, r.name AS room,
                       m.metric, m.value, m.unit, m.origin, FALSE AS forecast
                FROM app_measurement m
                JOIN app_smart_home_device d ON d.id = m.device_id
                JOIN app_smart_home_connection c ON c.id = d.connection_id
                '.$this->roomAt('m.measured_at').'
                LEFT JOIN app_room r ON r.id = a.room_id
                WHERE c.property_id = :property';
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function statistics(ExportRequest $request, array &$parameters, array &$where): string
    {
        $this->betweenDays($request, $parameters, $where, 's.day');
        $this->restrict($parameters, $where, 's.room_id', $request->room);
        $this->restrict($parameters, $where, 's.device_id', $request->device);

        return 'SELECT s.day, r.name AS room, d.name AS device, s.samples,
                       s.temperature_average AS "temperatureAverage", s.temperature_minimum AS "temperatureMinimum",
                       s.temperature_maximum AS "temperatureMaximum", s.target_average AS "targetAverage",
                       s.valve_average AS "valveAverage", s.minutes_above_target AS "minutesAboveTarget",
                       s.minutes_below_target AS "minutesBelowTarget", s.algorithm,
                       CAST(\'derived\' AS text) AS origin, FALSE AS forecast
                FROM app_daily_statistic s
                LEFT JOIN app_room r ON r.id = s.room_id
                LEFT JOIN app_smart_home_device d ON d.id = s.device_id
                LEFT JOIN app_smart_home_connection c ON c.id = d.connection_id
                WHERE (r.property_id = :property OR c.property_id = :property)';
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function heatingIntervals(ExportRequest $request, array &$parameters, array &$where): string
    {
        $this->between($request, $parameters, $where, 'i.started_at');
        $this->restrict($parameters, $where, 'i.room_id', $request->room);
        $this->restrict($parameters, $where, 'i.device_id', $request->device);

        return 'SELECT i.id, i.started_at AS "startedAt", i.ended_at AS "endedAt", i.seconds,
                       r.name AS room, d.name AS device, i.stage,
                       i.target_average AS "targetAverage", i.valve_average AS "valveAverage",
                       i.interrupted, i.algorithm,
                       CAST(\'derived\' AS text) AS origin, FALSE AS forecast
                FROM app_heating_interval i
                JOIN app_smart_home_device d ON d.id = i.device_id
                JOIN app_smart_home_connection c ON c.id = d.connection_id
                LEFT JOIN app_room r ON r.id = i.room_id
                WHERE c.property_id = :property';
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function controlHistory(ExportRequest $request, array &$parameters, array &$where): string
    {
        $this->between($request, $parameters, $where, 'g.created_at');
        $this->restrict($parameters, $where, 'a.room_id', $request->room);
        $this->restrict($parameters, $where, 'd.id', $request->device);

        return 'SELECT k.id, g.created_at AS "createdAt", g.operation, g.reason, g.state,
                       d.name AS device, k.state AS "commandState",
                       CAST(k.parameters AS text) AS parameters, k.problem
                FROM app_control_group g
                JOIN app_control_command k ON k.group_id = g.id
                JOIN app_smart_home_device d ON d.id = k.device_id
                '.$this->roomAt('g.created_at').'
                WHERE g.property_id = :property';
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function readings(ExportRequest $request, array &$parameters, array &$where): string
    {
        // Der Raum hängt am Erfassungsgerät und nicht an der Ablesung: Ein Gerät zählt für
        // den Raum, in dem es hängt.
        $this->restrict($parameters, $where, 'g.room_id', $request->room);
        $this->restrict($parameters, $where, 'b.id', $request->period);

        return 'SELECT m.id, b.name AS period, g.number AS device, r.name AS room,
                       m.consumption, m.start_value AS "startValue", m.end_value AS "endValue",
                       m.recorded_on AS "recordedOn", m.estimated, m.tenant_change AS "tenantChange",
                       m.origin, FALSE AS forecast
                FROM app_meter_reading m
                JOIN app_meter_device g ON g.id = m.device_id
                JOIN app_billing_period b ON b.id = m.period_id
                JOIN app_unit u ON u.id = b.unit_id
                LEFT JOIN app_room r ON r.id = g.room_id
                WHERE u.property_id = :property';
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function costs(ExportRequest $request, array &$parameters, array &$where): string
    {
        $this->restrict($parameters, $where, 'b.id', $request->period);

        return 'SELECT k.id, b.name AS period, c.kind, k.name, k.amount, k.currency,
                       k.origin, FALSE AS forecast
                FROM app_cost k
                JOIN app_billing_period b ON b.id = k.period_id
                JOIN app_unit u ON u.id = b.unit_id
                JOIN app_cost_category c ON c.id = k.category_id
                WHERE u.property_id = :property';
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function anomalies(ExportRequest $request, array &$parameters, array &$where): string
    {
        $this->between($request, $parameters, $where, 'a.started_at');
        $this->restrict($parameters, $where, 'a.room_id', $request->room);
        $this->restrict($parameters, $where, 'a.device_id', $request->device);

        return 'SELECT a.id, a.kind, a.severity, a.state, r.name AS room, d.name AS device,
                       a.started_at AS "startedAt", a.last_seen_at AS "lastSeenAt", a.ended_at AS "endedAt",
                       CAST(a.observation AS text) AS observation, a.coverage
                FROM app_anomaly a
                LEFT JOIN app_room r ON r.id = a.room_id
                LEFT JOIN app_smart_home_device d ON d.id = a.device_id
                WHERE a.property_id = :property';
    }

    /**
     * Die Zuordnung, die zum Zeitpunkt der Zeile galt. Ein Umzug verschiebt nichts rückwirkend.
     */
    private function roomAt(string $moment): string
    {
        return \sprintf(
            'LEFT JOIN app_device_room_assignment a ON a.device_id = d.id
                    AND a.valid_from <= %1$s AND (a.valid_until IS NULL OR a.valid_until > %1$s)',
            $moment,
        );
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function between(ExportRequest $request, array &$parameters, array &$where, string $field): void
    {
        if ($request->from instanceof \DateTimeImmutable) {
            $where[] = $field.' >= CAST(:from AS timestamptz)';
            $parameters['from'] = $request->from->format('Y-m-d H:i:sP');
        }

        if ($request->until instanceof \DateTimeImmutable) {
            $where[] = $field.' < CAST(:until AS timestamptz)';
            $parameters['until'] = $request->until->format('Y-m-d H:i:sP');
        }
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function betweenDays(ExportRequest $request, array &$parameters, array &$where, string $field): void
    {
        if ($request->from instanceof \DateTimeImmutable) {
            $where[] = $field.' >= CAST(:from AS date)';
            $parameters['from'] = $request->from->format('Y-m-d');
        }

        if ($request->until instanceof \DateTimeImmutable) {
            $where[] = $field.' < CAST(:until AS date)';
            $parameters['until'] = $request->until->format('Y-m-d');
        }
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<string>         $where
     */
    private function restrict(array &$parameters, array &$where, string $field, ?int $identifier): void
    {
        if (null === $identifier) {
            return;
        }

        $name = str_replace('.', '_', $field);
        $where[] = $field.' = :'.$name;
        $parameters[$name] = $identifier;
    }

    /**
     * Macht aus dem, was der Treiber liefert, ausgabefähige Werte.
     *
     * Ein Wahrheitswert wird zu „ja" oder „nein". `t` und `f` sind der Treiber und nicht
     * die Auskunft; in einer Tabellenkalkulation stünde sonst ein Buchstabe.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function clean(array $row): array
    {
        $cleaned = [];

        foreach ($row as $name => $value) {
            $cleaned[$name] = \is_bool($value) ? ($value ? 'ja' : 'nein') : $value;
        }

        return $cleaned;
    }
}
