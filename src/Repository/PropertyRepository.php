<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Property>
 */
class PropertyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Property::class);
    }

    /**
     * @return list<Property>
     */
    public function findActive(): array
    {
        return $this->findBy(['active' => true], ['name' => 'ASC']);
    }

    /**
     * @return list<Property>
     */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['name' => 'ASC']);
    }

    public function countActive(): int
    {
        return $this->count(['active' => true]);
    }

    public function save(Property $property): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($property);
        $manager->flush();
    }

    public function remove(Property $property): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($property);
        $manager->flush();
    }
}
