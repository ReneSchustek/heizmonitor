<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Abrechnungsperioden.
 *
 * Der Tag entscheidet, nicht das Jahr. Gefragt wird immer nach einem Zeitraum, der einen
 * Tag enthält oder an einen anderen grenzt — eine Jahreszahl gibt es hier nicht.
 *
 * @extends ServiceEntityRepository<BillingPeriod>
 */
class BillingPeriodRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingPeriod::class);
    }

    /**
     * @return list<BillingPeriod>
     */
    public function findForUnit(Unit $unit): array
    {
        return $this->findBy(['unit' => $unit], ['startsOn' => 'DESC']);
    }

    /**
     * Alle Perioden eines Objekts, über seine Einheiten hinweg.
     *
     * @return list<BillingPeriod>
     */
    public function findForProperty(Property $property): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.unit', 'u')
            ->andWhere('u.property = :property')
            ->setParameter('property', $property)
            ->orderBy('p.startsOn', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function hasAnyFor(Property $property): bool
    {
        return null !== $this->createQueryBuilder('p')
            ->select('p.id')
            ->join('p.unit', 'u')
            ->andWhere('u.property = :property')
            ->setParameter('property', $property)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Die Periode, in die dieser Tag fällt — je Einheit höchstens eine.
     */
    public function findCoveringDay(Unit $unit, \DateTimeImmutable $day): ?BillingPeriod
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.unit = :unit')
            ->andWhere('p.startsOn <= :day AND p.endsOn >= :day')
            ->setParameter('unit', $unit)
            ->setParameter('day', $day->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Die Periode unmittelbar vor dieser — die, deren letzter Tag am nächsten liegt.
     */
    public function findBefore(BillingPeriod $period): ?BillingPeriod
    {
        $found = $this->createQueryBuilder('p')
            ->andWhere('p.unit = :unit')
            ->andWhere('p.endsOn < :start')
            ->setParameter('unit', $period->getUnit())
            ->setParameter('start', $period->getStartsOn(), Types::DATE_IMMUTABLE)
            ->orderBy('p.endsOn', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return $found[0] ?? null;
    }

    /**
     * Die zuletzt endende Periode einer Einheit — Grundlage für den Vorschlag der nächsten.
     */
    public function findLatestFor(Unit $unit): ?BillingPeriod
    {
        $found = $this->createQueryBuilder('p')
            ->andWhere('p.unit = :unit')
            ->setParameter('unit', $unit)
            ->orderBy('p.endsOn', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return $found[0] ?? null;
    }

    /**
     * Ob sich ein Zeitraum mit einer vorhandenen Periode derselben Einheit überschneidet.
     *
     * Zwei Perioden über denselben Tag wären zwei Wahrheiten über dieselbe Rechnung.
     */
    public function overlaps(Unit $unit, \DateTimeImmutable $startsOn, \DateTimeImmutable $endsOn, ?int $ignore = null): bool
    {
        $query = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.unit = :unit')
            ->andWhere('p.startsOn <= :end AND p.endsOn >= :start')
            ->setParameter('unit', $unit)
            ->setParameter('start', $startsOn->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->setParameter('end', $endsOn->setTime(0, 0), Types::DATE_IMMUTABLE);

        if (null !== $ignore) {
            $query->andWhere('p.id <> :ignore')->setParameter('ignore', $ignore);
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }

    public function save(BillingPeriod $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(BillingPeriod $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
