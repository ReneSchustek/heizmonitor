<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Kostenposten einer Abrechnungsperiode.
 *
 * @extends ServiceEntityRepository<Cost>
 */
class CostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Cost::class);
    }

    /**
     * @return list<Cost>
     */
    public function findForPeriod(BillingPeriod $period): array
    {
        return $this->findBy(['period' => $period], ['name' => 'ASC']);
    }

    public function countForCategory(CostCategory $category): int
    {
        return $this->count(['category' => $category]);
    }

    public function save(Cost $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(Cost $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
