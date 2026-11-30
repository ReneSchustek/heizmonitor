<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Building;
use App\Entity\Property;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Einheiten eines Objekts.
 *
 * @extends ServiceEntityRepository<Unit>
 */
class UnitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Unit::class);
    }

    /**
     * @return list<Unit>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['name' => 'ASC']);
    }

    /**
     * @return list<Unit>
     */
    public function findActiveFor(Property $property): array
    {
        return $this->findBy(['property' => $property, 'active' => true], ['name' => 'ASC']);
    }

    /**
     * @return list<Unit>
     */
    public function findForBuilding(Building $building): array
    {
        return $this->findBy(['building' => $building], ['name' => 'ASC']);
    }

    public function countForBuilding(Building $building): int
    {
        return $this->count(['building' => $building]);
    }

    public function countFor(Property $property): int
    {
        return $this->count(['property' => $property]);
    }

    public function save(Unit $unit): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($unit);
        $manager->flush();
    }

    public function remove(Unit $unit): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($unit);
        $manager->flush();
    }
}
