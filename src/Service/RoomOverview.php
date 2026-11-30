<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Entity\Room;
use App\Enum\MeasurementMetric;
use App\Enum\TemperatureSource;
use App\Repository\RoomRepository;
use App\ValueObject\DatabaseMoment;
use App\ValueObject\Duration;
use App\ValueObject\LatestReading;
use App\ValueObject\RoomTarget;
use App\ValueObject\RoomTile;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Kacheln der Startseite aus den gespeicherten Messwerten.
 *
 * Gelesen wird aus der Messreihe, nicht an der Anlage. Ein Abruf an der Box machte die
 * wichtigste Seite der Anwendung von deren Erreichbarkeit abhängig — und langsam wie sie.
 *
 * Eine Abfrage für alle Räume. Der jüngste Wert je Gerät und Metrik entsteht in einem
 * seitlichen Verbund; eine Abfrage je Raum wäre bei dreißig Räumen dreißig Runden zur
 * Datenbank, jedes Mal, wenn jemand die Startseite öffnet.
 *
 * Was zu alt ist, wird nicht gezeigt. Wie alt „zu alt" ist, sagt der Takt der
 * Verbindung: Wer alle fünf Minuten misst, hat nach einer Viertelstunde ein Problem; wer
 * stündlich misst, noch lange nicht.
 */
final readonly class RoomOverview
{
    /**
     * So viele Takte darf ein Wert alt sein, bevor die Kachel ihn verschweigt. Zwei, weil
     * ein einzelner ausgefallener Durchlauf im Betrieb vorkommt und noch nichts bedeutet.
     */
    private const int STALE_AFTER_INTERVALS = 2;

    public function __construct(
        private Connection $database,
        private RoomRepository $rooms,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<RoomTile>
     */
    public function tilesFor(Property $property): array
    {
        $perRoom = $this->latestPerRoom($property);

        return array_map(
            fn (Room $room): RoomTile => $this->tile($room, $perRoom[(int) $room->getId()] ?? ['devices' => 0, 'readings' => []]),
            $this->rooms->findActiveFor($property),
        );
    }

    /**
     * @param array{devices: int, readings: list<LatestReading>} $found
     */
    private function tile(Room $room, array $found): RoomTile
    {
        $readings = $found['readings'];

        if ([] === $readings) {
            return new RoomTile($room, devices: $found['devices']);
        }

        $temperatures = TemperatureSource::bestOf(array_values(array_map(
            static fn (LatestReading $reading): array => [$reading->source, $reading->value],
            array_filter($readings, static fn (LatestReading $reading): bool => $reading->is(MeasurementMetric::Temperature)),
        )));
        $valves = $this->valuesOf($readings, MeasurementMetric::Valve);
        $newest = $this->newestOf($readings);

        return new RoomTile(
            $room,
            $this->averageOf($temperatures),
            $this->targetsOf($readings),
            $this->averageOf($valves),
            $newest,
            $this->isStale($newest, $readings),
            $found['devices'],
        );
    }

    /**
     * Die Sollwerte einzeln, je Gerät einer — gemittelt wird über sie ausdrücklich nicht.
     *
     * @param list<LatestReading> $readings
     *
     * @return list<RoomTarget>
     */
    private function targetsOf(array $readings): array
    {
        $targets = [];

        foreach ($readings as $reading) {
            if ($reading->is(MeasurementMetric::Target)) {
                $targets[] = new RoomTarget($reading->device, $reading->value);
            }
        }

        return $targets;
    }

    /**
     * @param list<LatestReading> $readings
     *
     * @return list<float>
     */
    private function valuesOf(array $readings, MeasurementMetric $metric): array
    {
        $values = [];

        foreach ($readings as $reading) {
            if ($reading->is($metric)) {
                $values[] = $reading->value;
            }
        }

        return $values;
    }

    /**
     * @param list<float> $values
     */
    private function averageOf(array $values): ?float
    {
        return [] === $values ? null : array_sum($values) / \count($values);
    }

    /**
     * @param non-empty-list<LatestReading> $readings
     */
    private function newestOf(array $readings): \DateTimeImmutable
    {
        return max(array_map(static fn (LatestReading $reading): \DateTimeImmutable => $reading->measuredAt, $readings));
    }

    /**
     * Ob der jüngste Wert des Raums zu alt ist — gemessen am längsten Takt seiner Geräte.
     *
     * Am längsten und nicht am kürzesten: Ein stündlich abgefragtes Gerät im selben Raum
     * ließe die Kachel sonst dauernd als veraltet erscheinen.
     *
     * @param non-empty-list<LatestReading> $readings
     */
    private function isStale(\DateTimeImmutable $newest, array $readings): bool
    {
        $allowed = 0;

        foreach ($readings as $reading) {
            $allowed = max($allowed, Duration::seconds($reading->interval));
        }

        return $newest->getTimestamp() + $allowed * self::STALE_AFTER_INTERVALS < $this->clock->now()->getTimestamp();
    }

    /**
     * Der jüngste Wert je Gerät und Metrik, für alle Räume in einer Abfrage.
     *
     * Der seitliche Verbund liefert je Gerät und Metrik genau eine Zeile — die jüngste.
     * Er bleibt links verbunden, damit ein Gerät ohne jeden Messwert trotzdem mitzählt:
     * „Noch kein Wert" ist eine andere Auskunft als „kein Gerät".
     *
     * @return array<int, array{devices: int, readings: list<LatestReading>}>
     */
    private function latestPerRoom(Property $property): array
    {
        $rows = $this->database->fetchAllAssociative(
            'SELECT r.id AS room, d.id AS device_id, d.name AS device, '.TemperatureSource::rankOf('d').' AS source,
                    v.metric AS metric, v.value AS value, v.measured_at AS measured_at,
                    COALESCE(c.poll_interval, :fallback) AS poll_interval
             FROM app_room r
             JOIN app_smart_home_device d ON d.room_id = r.id AND d.active
             JOIN app_smart_home_connection c ON c.id = d.connection_id
             LEFT JOIN LATERAL (
                 SELECT DISTINCT ON (m.metric) m.metric, m.value, m.measured_at
                 FROM app_measurement m
                 WHERE m.device_id = d.id AND m.metric IN (:metrics)
                 ORDER BY m.metric, m.measured_at DESC
             ) v ON TRUE
             WHERE r.property_id = :property AND r.active
             ORDER BY r.id, d.name, v.metric',
            [
                'property' => (int) $property->getId(),
                'fallback' => $this->settings->raw('polling.interval'),
                'metrics' => [
                    MeasurementMetric::Temperature->value,
                    MeasurementMetric::Target->value,
                    MeasurementMetric::Valve->value,
                ],
            ],
            ['metrics' => ArrayParameterType::STRING],
        );

        /** @var array<int, array{devices: array<int, true>, readings: list<LatestReading>}> $perRoom */
        $perRoom = [];

        foreach ($rows as $row) {
            $room = (int) $row['room'];
            $perRoom[$room] ??= ['devices' => [], 'readings' => []];
            $perRoom[$room]['devices'][(int) $row['device_id']] = true;

            $moment = DatabaseMoment::orNull($row['measured_at']);

            // Ohne Metrik hat das Gerät noch nie etwas geliefert; gezählt ist es oben schon.
            if (null === $row['metric'] || null === $moment) {
                continue;
            }

            $perRoom[$room]['readings'][] = new LatestReading(
                (string) $row['device'],
                MeasurementMetric::from((string) $row['metric']),
                (float) $row['value'],
                $moment,
                new \DateInterval((string) $row['poll_interval']),
                TemperatureSource::from((int) $row['source']),
            );
        }

        return array_map(
            static fn (array $room): array => ['devices' => \count($room['devices']), 'readings' => $room['readings']],
            $perRoom,
        );
    }
}
