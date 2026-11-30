<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DeviceGroup;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die eigenen Gerätegruppen.
 *
 * @extends ServiceEntityRepository<DeviceGroup>
 */
class DeviceGroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DeviceGroup::class);
    }

    /**
     * @return list<DeviceGroup>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['name' => 'ASC']);
    }

    public function save(DeviceGroup $group): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($group);
        $manager->flush();
    }

    public function remove(DeviceGroup $group): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($group);
        $manager->flush();
    }
}
