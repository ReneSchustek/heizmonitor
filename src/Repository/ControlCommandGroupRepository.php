<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ControlCommandGroup;
use App\Entity\Property;
use App\Enum\ControlGroupState;
use App\ValueObject\AnalysisPeriod;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Steueraktionen.
 *
 * @extends ServiceEntityRepository<ControlCommandGroup>
 */
class ControlCommandGroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ControlCommandGroup::class);
    }

    /**
     * Die jüngsten Aktionen eines Objekts — neueste zuerst.
     *
     * @return list<ControlCommandGroup>
     */
    public function findLatest(Property $property, int $limit = 20): array
    {
        /** @var list<ControlCommandGroup> $groups */
        $groups = $this->createQueryBuilder('g')
            ->andWhere('g.property = :property')
            ->setParameter('property', $property)
            ->orderBy('g.createdAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $groups;
    }

    /**
     * Die Aktionen eines Objekts in einem Zeitraum, gefiltert.
     *
     * Gelesen wird aus den Aktionen selbst. Es gibt keine zweite Ablage für die
     * Historie: Eine zweite Ablage liefe von der ersten weg, und niemand wüsste danach,
     * welche gilt.
     *
     * @param array{room?: ?int, device?: ?int, actor?: ?int, state?: ?string} $filter
     *
     * @return list<ControlCommandGroup>
     */
    public function findHistory(Property $property, AnalysisPeriod $period, array $filter = []): array
    {
        $query = $this->createQueryBuilder('g')
            ->andWhere('g.property = :property')
            ->andWhere('g.createdAt >= :from')
            ->andWhere('g.createdAt < :until')
            ->setParameter('property', $property)
            ->setParameter('from', $period->from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $period->until, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('g.createdAt', \SortDirection::Descending);

        if (null !== ($filter['state'] ?? null)) {
            $query->andWhere('g.state = :state')->setParameter('state', ControlGroupState::from($filter['state']));
        }

        if (null !== ($filter['actor'] ?? null)) {
            $query->andWhere('g.actor = :actor')->setParameter('actor', $filter['actor']);
        }

        if (null !== ($filter['device'] ?? null) || null !== ($filter['room'] ?? null)) {
            $query->join('g.commands', 'c')->join('c.device', 'd');
        }

        if (null !== ($filter['device'] ?? null)) {
            $query->andWhere('d.id = :device')->setParameter('device', $filter['device']);
        }

        if (null !== ($filter['room'] ?? null)) {
            $query->andWhere('d.room = :room')->setParameter('room', $filter['room']);
        }

        /** @var list<ControlCommandGroup> $groups */
        $groups = $query->getQuery()->getResult();

        return $groups;
    }

    /**
     * Die Aktionen, die einen Zeitraum berühren — für die Markierungen im Verlauf.
     *
     * @return list<ControlCommandGroup>
     */
    public function findBetween(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        /** @var list<ControlCommandGroup> $groups */
        $groups = $this->createQueryBuilder('g')
            ->andWhere('g.property = :property')
            ->andWhere('g.createdAt >= :from')
            ->andWhere('g.createdAt < :until')
            ->setParameter('property', $property)
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('g.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $groups;
    }

    public function save(ControlCommandGroup $group): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($group);
        $manager->flush();
    }
}
