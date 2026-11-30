<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DashboardPreference;
use App\Entity\Property;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Einrichtung der Übersicht je Konto.
 *
 * @extends ServiceEntityRepository<DashboardPreference>
 */
class DashboardPreferenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DashboardPreference::class);
    }

    public function findFor(User $user, Property $property): ?DashboardPreference
    {
        return $this->findOneBy(['user' => $user, 'property' => $property]);
    }

    public function save(DashboardPreference $preference): void
    {
        $this->getEntityManager()->persist($preference);
        $this->getEntityManager()->flush();
    }
}
