<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CostCategory;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Kostenarten eines Objekts.
 *
 * @extends ServiceEntityRepository<CostCategory>
 */
class CostCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CostCategory::class);
    }

    /**
     * @return list<CostCategory>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['name' => 'ASC']);
    }

    /**
     * Was zur Auswahl steht. Eine abgeschaltete Kostenart bleibt an ihren Posten stehen und
     * verschwindet nur aus der Auswahl.
     *
     * @return list<CostCategory>
     */
    public function findActiveFor(Property $property): array
    {
        return $this->findBy(['property' => $property, 'active' => true], ['name' => 'ASC']);
    }

    public function save(CostCategory $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(CostCategory $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
