<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Property;
use App\Entity\TemporaryOverride;
use App\Enum\ControlGroupState;
use App\Enum\OverrideKind;
use App\Enum\OverrideState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Auszeiten.
 *
 * Die Fälligkeit wird abgefragt, nicht gemerkt. Ein Neustart der Anwendung darf keine
 * geplante Wiederherstellung verlieren; deshalb steht sie in der Datenbank und wird bei
 * jedem Lauf neu gesucht.
 *
 * @extends ServiceEntityRepository<TemporaryOverride>
 */
class TemporaryOverrideRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TemporaryOverride::class);
    }

    /**
     * @return list<TemporaryOverride>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['startsAt' => 'DESC']);
    }

    /**
     * Was gerade läuft oder noch bevorsteht — das, worüber die Oberfläche berichtet.
     *
     * @return list<TemporaryOverride>
     */
    public function findOpenFor(Property $property): array
    {
        return $this->findBy(
            [
                'property' => $property,
                'state' => [OverrideState::Planned, OverrideState::Active, OverrideState::Restoring, OverrideState::Failed],
            ],
            ['startsAt' => 'ASC'],
        );
    }

    /**
     * Die Auszeiten, an denen gerade ein abweichender Wert steht.
     *
     * @return list<TemporaryOverride>
     */
    public function findDeviatingFor(Property $property): array
    {
        return $this->findBy(
            ['property' => $property, 'state' => [OverrideState::Active, OverrideState::Restoring, OverrideState::Failed]],
            ['endsAt' => 'ASC'],
        );
    }

    /**
     * Die Auszeiten, deren Beginn erreicht ist.
     *
     * @return list<TemporaryOverride>
     */
    public function findDueToStart(\DateTimeImmutable $now): array
    {
        return $this->dueQuery('o.state = :planned AND o.startsAt <= :now', $now)
            ->setParameter('planned', OverrideState::Planned->value)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die Auszeiten, deren Ende erreicht ist.
     *
     * @return list<TemporaryOverride>
     */
    public function findDueToEnd(\DateTimeImmutable $now): array
    {
        return $this->dueQuery('o.state = :active AND o.endsAt <= :now', $now)
            ->setParameter('active', OverrideState::Active->value)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die Wiederherstellungen, deren nächster Versuch fällig ist.
     *
     * @return list<TemporaryOverride>
     */
    public function findDueToRetry(\DateTimeImmutable $now): array
    {
        return $this->dueQuery('o.state = :restoring AND o.nextAttemptAt IS NOT NULL AND o.nextAttemptAt <= :now', $now)
            ->setParameter('restoring', OverrideState::Restoring->value)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die laufenden Auszeiten, deren letzte Gegenprobe älter ist als der Abstand.
     *
     * @return list<TemporaryOverride>
     */
    public function findDueToHold(\DateTimeImmutable $now, \DateTimeImmutable $checkedBefore): array
    {
        return $this->dueQuery('o.state = :active AND o.endsAt > :now AND (o.checkedAt IS NULL OR o.checkedAt <= :before)', $now)
            ->setParameter('active', OverrideState::Active->value)
            ->setParameter('before', $checkedBefore, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die beendeten Auszeiten, deren Urlaubszeitraum noch in der Anlage stehen kann.
     *
     * Was vor dem Stichtag endete, ist aufgegeben und steht als Hinweis an der Auszeit.
     *
     * @return list<TemporaryOverride>
     */
    public function findVacationsToWithdraw(\DateTimeImmutable $endedAfter): array
    {
        return $this->createQueryBuilder('o')
            ->leftJoin('o.vacationWithdrawnBy', 'w')
            ->andWhere('o.vacationBy IS NOT NULL')
            ->andWhere('o.endsAt > :endedAfter')
            ->setParameter('endedAfter', $endedAfter, Types::DATETIMETZ_IMMUTABLE)
            ->andWhere('o.state IN (:ended)')
            ->andWhere('w.id IS NULL OR w.state <> :completed')
            ->setParameter('ended', [
                OverrideState::Restoring->value,
                OverrideState::Completed->value,
                OverrideState::Failed->value,
                OverrideState::Cancelled->value,
            ])
            ->setParameter('completed', ControlGroupState::Completed->value)
            ->orderBy('o.endsAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Ob sich ein Zeitraum mit einem bereits geplanten oder laufenden überschneidet.
     *
     * Zwei Urlaube über dieselbe Wohnung sind kein Sonderfall, sondern ein Widerspruch:
     * Welcher Vorzustand beim Ende gälte, wäre nicht mehr zu sagen.
     */
    public function overlaps(Property $property, OverrideKind $kind, \DateTimeImmutable $from, \DateTimeImmutable $until, ?int $ignore = null): bool
    {
        $query = $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->andWhere('o.property = :property')
            ->andWhere('o.kind = :kind')
            ->andWhere('o.state IN (:open)')
            ->andWhere('o.startsAt < :until AND o.endsAt > :from')
            ->setParameter('property', $property)
            ->setParameter('kind', $kind->value)
            ->setParameter('open', [
                OverrideState::Planned->value,
                OverrideState::Active->value,
                OverrideState::Restoring->value,
            ])
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE);

        if (null !== $ignore) {
            $query->andWhere('o.id <> :ignore')->setParameter('ignore', $ignore);
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }

    public function save(TemporaryOverride $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(TemporaryOverride $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }

    /**
     * Der gemeinsame Aufbau der Fälligkeitsabfragen.
     *
     * Der Zeitpunkt wird ausdrücklich als Zeitstempel mit Zone gebunden. Ohne Angabe der Art
     * bindet Doctrine ihn ohne Zone, und der Vergleich verschiebt sich um den Zonenversatz.
     */
    private function dueQuery(string $condition, \DateTimeImmutable $now): \Doctrine\ORM\QueryBuilder
    {
        return $this->createQueryBuilder('o')
            ->andWhere($condition)
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('o.startsAt', \SortDirection::Ascending);
    }
}
