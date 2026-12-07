<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Anomaly;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\Enum\AnomalyState;
use App\Enum\FindingSeverity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die erkannten Auffälligkeiten.
 *
 * Eine fortdauernde ist ein Datensatz. Der Prüflauf sucht deshalb zuerst die laufende
 * Auffälligkeit derselben Art am selben Gegenstand — und legt nur an, wenn es keine gibt.
 *
 * @extends ServiceEntityRepository<Anomaly>
 */
class AnomalyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Anomaly::class);
    }

    /**
     * Die noch laufende Auffälligkeit dieser Art an diesem Gegenstand.
     *
     * Auch eine verworfene zählt. Sonst legte der nächste Lauf sie neu an, und das
     * Verwerfen wäre ein Klick ohne Wirkung.
     */
    public function findRunning(AnomalyKind $kind, Property $property, ?Room $room, ?SmartHomeDevice $device): ?Anomaly
    {
        $builder = $this->createQueryBuilder('a')
            ->andWhere('a.property = :property')
            ->andWhere('a.kind = :kind')
            ->andWhere('a.endedAt IS NULL')
            ->setParameter('property', $property)
            ->setParameter('kind', $kind)
            ->addOrderBy('a.startedAt', \SortDirection::Descending)
            ->setMaxResults(1);

        return $this->scoped($builder, $room, $device)->getQuery()->getOneOrNullResult();
    }

    /**
     * Was noch läuft. Der Prüflauf braucht nur das; die Geschichte wächst ohne Grenze.
     *
     * @return list<Anomaly>
     */
    public function findOngoing(Property $property): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.property = :property')
            ->andWhere('a.endedAt IS NULL')
            ->setParameter('property', $property)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die zuletzt verworfene Auffälligkeit dieser Art — für die Sperrfrist.
     */
    public function findLastDismissed(AnomalyKind $kind, Property $property, ?Room $room, ?SmartHomeDevice $device): ?Anomaly
    {
        $builder = $this->createQueryBuilder('a')
            ->andWhere('a.property = :property')
            ->andWhere('a.kind = :kind')
            ->andWhere('a.state = :state')
            ->setParameter('property', $property)
            ->setParameter('kind', $kind)
            ->setParameter('state', AnomalyState::Dismissed)
            ->addOrderBy('a.handledAt', \SortDirection::Descending)
            ->setMaxResults(1);

        return $this->scoped($builder, $room, $device)->getQuery()->getOneOrNullResult();
    }

    /**
     * Die offenen Auffälligkeiten ab einem Schweregrad — der Bestand der Startseite.
     *
     * @param list<FindingSeverity> $severities
     *
     * @return list<Anomaly>
     */
    public function findOpenAtLeast(Property $property, array $severities): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('room', 'device')
            ->leftJoin('a.room', 'room')
            ->leftJoin('a.device', 'device')
            ->andWhere('a.property = :property')
            ->andWhere('a.state IN (:states)')
            ->andWhere('a.severity IN (:severities)')
            ->setParameter('property', $property)
            ->setParameter('states', [AnomalyState::Open, AnomalyState::Acknowledged])
            ->setParameter('severities', $severities)
            ->addOrderBy('a.startedAt', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die gefilterte Liste der Übersicht.
     *
     * @return list<Anomaly>
     */
    public function findFiltered(
        Property $property,
        ?AnomalyState $state,
        ?FindingSeverity $severity,
        ?Room $room,
        ?\DateTimeImmutable $since,
    ): array {
        $builder = $this->createQueryBuilder('a')
            ->addSelect('room', 'device')
            ->leftJoin('a.room', 'room')
            ->leftJoin('a.device', 'device')
            ->andWhere('a.property = :property')
            ->setParameter('property', $property)
            ->addOrderBy('a.startedAt', \SortDirection::Descending);

        if (null !== $state) {
            $builder = $builder->andWhere('a.state = :state')->setParameter('state', $state);
        }

        if (null !== $severity) {
            $builder = $builder->andWhere('a.severity = :severity')->setParameter('severity', $severity);
        }

        if ($room instanceof Room) {
            $builder = $builder->andWhere('a.room = :room')->setParameter('room', $room);
        }

        if ($since instanceof \DateTimeImmutable) {
            $builder = $builder->andWhere('a.startedAt >= :since')
                ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE);
        }

        return $builder->getQuery()->getResult();
    }

    public function countOpen(Property $property): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->andWhere('a.property = :property')
            ->andWhere('a.state IN (:states)')
            ->setParameter('property', $property)
            ->setParameter('states', [AnomalyState::Open, AnomalyState::Acknowledged])
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function save(Anomaly $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    /**
     * Sichert einen Prüflauf in einem Schreibvorgang.
     *
     * @param list<Anomaly> $anomalies
     */
    public function saveAll(array $anomalies): void
    {
        $manager = $this->getEntityManager();

        array_walk($anomalies, static function (Anomaly $anomaly) use ($manager): void {
            $manager->persist($anomaly);
        });

        $manager->flush();
    }

    /**
     * Grenzt eine Abfrage auf den Gegenstand ein — leerer Raum heißt ausdrücklich „ohne".
     */
    private function scoped(QueryBuilder $builder, ?Room $room, ?SmartHomeDevice $device): QueryBuilder
    {
        $builder = $room instanceof Room
            ? $builder->andWhere('a.room = :room')->setParameter('room', $room)
            : $builder->andWhere('a.room IS NULL');

        return $device instanceof SmartHomeDevice
            ? $builder->andWhere('a.device = :device')->setParameter('device', $device)
            : $builder->andWhere('a.device IS NULL');
    }
}
