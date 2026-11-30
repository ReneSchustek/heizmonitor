<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\HeatingInterval;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Heizintervalle.
 *
 * @extends ServiceEntityRepository<HeatingInterval>
 */
class HeatingIntervalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HeatingInterval::class);
    }

    /**
     * Die Intervalle eines Geräts, die in einem Fenster beginnen — was eine Neuberechnung
     * ersetzt.
     *
     * @return list<HeatingInterval>
     */
    public function findBetween(SmartHomeDevice $device, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        /** @var list<HeatingInterval> $intervals */
        $intervals = $this->createQueryBuilder('i')
            ->andWhere('i.device = :device')
            ->andWhere('i.startedAt >= :from')
            ->andWhere('i.startedAt < :until')
            ->setParameter('device', $device)
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('i.startedAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $intervals;
    }

    /**
     * Das Intervall, das zu einem Zeitpunkt läuft, also davor begann und danach endet oder
     * offen ist. Sein Beginn ist der Anfang dessen, was eine Neuberechnung anfassen muss.
     *
     * Ohne diese Frage schnitte eine Neuberechnung ab Mitternacht ein Intervall
     * auseinander, das um 23:40 begonnen hat.
     */
    public function findOverlapping(SmartHomeDevice $device, \DateTimeImmutable $moment): ?HeatingInterval
    {
        $interval = $this->createQueryBuilder('i')
            ->andWhere('i.device = :device')
            ->andWhere('i.startedAt < :moment')
            ->andWhere('i.endedAt IS NULL OR i.endedAt > :moment')
            ->setParameter('device', $device)
            ->setParameter('moment', $moment, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('i.startedAt', \SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $interval instanceof HeatingInterval ? $interval : null;
    }

    /**
     * Die Intervalle eines Objekts an einem Tag, nach Raum und Beginn geordnet.
     *
     * Eine Abfrage für die ganze Seite: Eine je Raum wäre bei dreißig Räumen dreißig
     * Runden zur Datenbank.
     *
     * @return list<HeatingInterval>
     */
    public function findForDay(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        /** @var list<HeatingInterval> $intervals */
        $intervals = $this->createQueryBuilder('i')
            ->addSelect('r', 'd')
            ->join('i.room', 'r')
            ->join('i.device', 'd')
            ->andWhere('r.property = :property')
            ->andWhere('i.startedAt < :until')
            ->andWhere('i.endedAt IS NULL OR i.endedAt > :from')
            ->setParameter('property', $property)
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('r.position', \SortDirection::Ascending)
            ->addOrderBy('r.name', \SortDirection::Ascending)
            ->addOrderBy('i.startedAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $intervals;
    }

    /**
     * Die Intervalle eines Raums, die den Zeitraum berühren.
     *
     * @return list<HeatingInterval>
     */
    public function findForRoomBetween(Room $room, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        /** @var list<HeatingInterval> $intervals */
        $intervals = $this->createQueryBuilder('i')
            ->andWhere('i.room = :room')
            ->andWhere('i.startedAt < :until')
            ->andWhere('i.endedAt IS NULL OR i.endedAt > :from')
            ->setParameter('room', $room)
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('i.startedAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $intervals;
    }

    /**
     * Die Verfahren, nach denen die Intervalle eines Objekts berechnet sind. Weicht eines
     * von der aktuellen Fassung ab, steht Bestand aus einem älteren Verfahren da.
     *
     * @return list<string>
     */
    public function algorithmsOf(Property $property): array
    {
        /** @var list<array{algorithm: string}> $rows */
        $rows = $this->createQueryBuilder('i')
            ->select('DISTINCT i.algorithm AS algorithm')
            ->join('i.device', 'd')
            ->join('d.connection', 'c')
            ->andWhere('c.property = :property')
            ->setParameter('property', $property)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): string => $row['algorithm'], $rows);
    }

    /**
     * @param list<HeatingInterval> $intervals
     */
    public function saveAll(array $intervals): void
    {
        if ([] === $intervals) {
            return;
        }

        $manager = $this->getEntityManager();

        // Ein Schreibvorgang für den ganzen Stapel: Ein `flush()` je Intervall wäre bei
        // einer Neuberechnung über Monate eine Datenbankrunde je Zeitraum.
        array_walk($intervals, static function (HeatingInterval $interval) use ($manager): void {
            $manager->persist($interval);
        });

        $manager->flush();
    }

    /**
     * @param list<HeatingInterval> $intervals
     */
    public function removeAll(array $intervals): void
    {
        if ([] === $intervals) {
            return;
        }

        $manager = $this->getEntityManager();

        array_walk($intervals, static function (HeatingInterval $interval) use ($manager): void {
            $manager->remove($interval);
        });

        $manager->flush();
    }
}
