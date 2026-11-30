<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DeviceCapability;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Fähigkeiten der übernommenen Geräte.
 *
 * @extends ServiceEntityRepository<DeviceCapability>
 */
class DeviceCapabilityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DeviceCapability::class);
    }
}
