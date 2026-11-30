<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Building;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Gebäude eines Objekts.
 *
 * Jede Abfrage nennt das Objekt. Ein Finder ohne diese Einschränkung wäre der Weg, auf dem
 * Daten eines fremden Objekts in eine Liste geraten — und zwar unbemerkt.
 *
 * @extends ServiceEntityRepository<Building>
 */
class BuildingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Building::class);
    }

    /**
     * @return list<Building>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['name' => 'ASC']);
    }

    /**
     * @return list<Building>
     */
    public function findActiveFor(Property $property): array
    {
        return $this->findBy(['property' => $property, 'active' => true], ['name' => 'ASC']);
    }

    public function save(Building $building): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($building);
        $manager->flush();
    }

    public function remove(Building $building): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($building);
        $manager->flush();
    }
}
