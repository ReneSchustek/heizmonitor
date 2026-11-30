<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Enum\ValueOrigin;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Messreihen.
 *
 * Geschrieben wird in Stapeln, ein `flush()` je Durchlauf. Ein Schreibvorgang je
 * Messwert wäre bei zwanzig Geräten und sechs Metriken hundertzwanzig Datenbankrunden alle
 * fünf Minuten.
 *
 * @extends ServiceEntityRepository<Measurement>
 */
class MeasurementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Measurement::class);
    }

    /**
     * Schreibt Messwerte in einer einzigen Anweisung, ohne den Umweg über Entitäten.
     *
     * Nur für erzeugte Reihen. Ein Demo-Bestand über ein Jahr hat Hunderttausende
     * Zeilen; jede einzeln durch den Entity Manager zu führen dauerte Minuten und füllte
     * dabei den Speicher. Der laufende Betrieb schreibt weiter über `saveAll()` — dort
     * geht es um ein paar Dutzend Werte je Runde, und die Entität prüft ihre Zusagen.
     *
     * Ein Wert, den es zu diesem Zeitpunkt schon gibt, wird übergangen statt zu scheitern.
     *
     * @param list<array{device: int, measuredAt: \DateTimeImmutable, metric: MeasurementMetric, value: float}> $rows
     *
     * @return int wie viele Zeilen entstanden sind
     */
    public function insertMany(array $rows): int
    {
        if ([] === $rows) {
            return 0;
        }

        $values = [];
        $parameters = [];

        foreach ($rows as $index => $row) {
            $values[] = \sprintf('(:d%1$d, :m%1$d, :k%1$d, :v%1$d, :u%1$d, :o%1$d)', $index);
            $parameters['d'.$index] = $row['device'];
            $parameters['m'.$index] = $row['measuredAt']->format('Y-m-d H:i:sP');
            $parameters['k'.$index] = $row['metric']->value;
            $parameters['v'.$index] = \sprintf('%.3F', $row['value']);
            $parameters['u'.$index] = $row['metric']->unit();
            $parameters['o'.$index] = ValueOrigin::Measured->value;
        }

        return (int) $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO app_measurement (device_id, measured_at, metric, value, unit, origin) VALUES '
            .implode(', ', $values)
            .' ON CONFLICT (device_id, metric, measured_at) DO NOTHING',
            $parameters,
        );
    }

    /**
     * Welche Metriken für dieses Gerät zu diesem Zeitpunkt schon dastehen.
     *
     * Damit wird eine doppelt zugestellte Nachricht wirkungslos, ohne dass die Datenbank
     * einen Fehler werfen muss. Der eindeutige Schlüssel bleibt trotzdem: Er ist die
     * Zusage, nicht die Prüfung davor.
     *
     * @return list<string>
     */
    public function metricsAt(SmartHomeDevice $device, \DateTimeImmutable $moment): array
    {
        /** @var list<array{metric: MeasurementMetric}> $rows */
        $rows = $this->createQueryBuilder('m')
            ->select('m.metric')
            ->andWhere('m.device = :device')
            ->andWhere('m.measuredAt = :moment')
            ->setParameter('device', $device)
            ->setParameter('moment', $moment, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): string => $row['metric']->value, $rows);
    }

    /**
     * @param list<Measurement> $measurements
     */
    public function saveAll(array $measurements): void
    {
        if ([] === $measurements) {
            return;
        }

        $manager = $this->getEntityManager();

        array_walk($measurements, static function (Measurement $measurement) use ($manager): void {
            $manager->persist($measurement);
        });

        $manager->flush();
    }

    /**
     * Was seit einem Zeitpunkt je Raum gemessen wurde — mit dem Raum von damals.
     *
     * Der Raum kommt aus der Zuordnung zum Messzeitpunkt und nicht aus dem Gerät: Sonst
     * stünde nach einem Umzug die halbe Vergangenheit im neuen Raum.
     *
     * @return list<array{room: int, name: string, metric: string, average: float, lowest: float, highest: float, samples: int}>
     */
    public function perRoomSince(Property $property, \DateTimeImmutable $since): array
    {
        /** @var list<array{room: int, name: string, metric: string, average: string, lowest: string, highest: string, samples: int}> $rows */
        $rows = $this->getEntityManager()->createQuery(
            'SELECT r.id AS room, r.name AS name, m.metric AS metric,
                    AVG(m.value) AS average, MIN(m.value) AS lowest, MAX(m.value) AS highest, COUNT(m.id) AS samples
             FROM App\Entity\Measurement m
             JOIN m.device d
             JOIN App\Entity\DeviceRoomAssignment a WITH a.device = d
                  AND a.validFrom <= m.measuredAt
                  AND (a.validUntil IS NULL OR a.validUntil > m.measuredAt)
             JOIN a.room r
             JOIN d.connection c
             WHERE c.property = :property AND m.measuredAt >= :since
             GROUP BY r.id, r.name, m.metric
             ORDER BY r.name ASC, m.metric ASC'
        )
            ->setParameter('property', $property)
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)
            ->getResult();

        return array_map(static fn (array $row): array => [
            'room' => (int) $row['room'],
            'name' => $row['name'],
            'metric' => $row['metric'],
            'average' => (float) $row['average'],
            'lowest' => (float) $row['lowest'],
            'highest' => (float) $row['highest'],
            'samples' => (int) $row['samples'],
        ], $rows);
    }

    /**
     * Der jüngste Wert einer Größe je Gerät.
     *
     * Eine Abfrage für alle Geräte. Eine je Gerät ergäbe bei zwanzig Thermostaten zwanzig
     * Runden zur Datenbank, und das alle fünf Minuten für einen Prüflauf.
     *
     * `DISTINCT ON` ist PostgreSQL-eigen und hier richtig: Die Anwendung läuft auf
     * PostgreSQL, und der Umweg über eine Unterabfrage mit `MAX(measured_at)` wäre langsamer
     * und schwerer zu lesen.
     *
     * @return array<int, float> Gerätekennung auf Wert
     */
    public function latestPerDevice(Property $property, MeasurementMetric $metric): array
    {
        /** @var list<array{device_id: int, value: string}> $rows */
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT DISTINCT ON (m.device_id) m.device_id, m.value
               FROM app_measurement m
               JOIN app_smart_home_device d ON d.id = m.device_id
               JOIN app_smart_home_connection c ON c.id = d.connection_id
              WHERE c.property_id = :property AND m.metric = :metric
              ORDER BY m.device_id, m.measured_at DESC',
            ['property' => $property->getId(), 'metric' => $metric->value],
        );

        $latest = [];

        foreach ($rows as $row) {
            $latest[(int) $row['device_id']] = (float) $row['value'];
        }

        return $latest;
    }
}
