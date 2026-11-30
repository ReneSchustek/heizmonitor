<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MonthlyStatistic;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Monatskennzahlen.
 *
 * @extends ServiceEntityRepository<MonthlyStatistic>
 */
class MonthlyStatisticRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MonthlyStatistic::class);
    }
}
