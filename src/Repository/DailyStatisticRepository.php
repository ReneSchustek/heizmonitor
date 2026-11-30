<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DailyStatistic;
use App\Entity\Property;
use App\ValueObject\DatabaseMoment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Tageskennzahlen.
 *
 * @extends ServiceEntityRepository<DailyStatistic>
 */
class DailyStatisticRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DailyStatistic::class);
    }

    /**
     * Die Tage, für die es überhaupt eine Verdichtung gibt — als `Y-m-d`.
     *
     * @return list<string>
     */
    public function daysWithin(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        /** @var list<array{day: \DateTimeImmutable}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('DISTINCT s.day AS day')
            ->leftJoin('s.device', 'd')
            ->leftJoin('d.connection', 'c')
            ->leftJoin('s.room', 'r')
            ->andWhere('c.property = :property OR r.property = :property')
            ->andWhere('s.day >= :from')
            ->andWhere('s.day < :until')
            ->setParameter('property', $property)
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('until', $until, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): string => $row['day']->format('Y-m-d'), $rows);
    }

    /**
     * Wann für dieses Objekt zuletzt verdichtet wurde. `null` heißt: noch nie.
     *
     * Die Frage gilt dem Objekt und nicht der Anwendung: Ein zweites Objekt, das nachts
     * durchläuft, verdeckte sonst, dass für dieses seit Wochen nichts mehr entsteht.
     */
    public function lastComputedAt(Property $property): ?\DateTimeImmutable
    {
        $latest = $this->createQueryBuilder('s')
            ->select('MAX(s.computedAt)')
            ->leftJoin('s.device', 'd')
            ->leftJoin('d.connection', 'c')
            ->leftJoin('s.room', 'r')
            ->andWhere('c.property = :property OR r.property = :property')
            ->setParameter('property', $property)
            ->getQuery()
            ->getSingleScalarResult();

        return DatabaseMoment::orNull($latest);
    }
}
