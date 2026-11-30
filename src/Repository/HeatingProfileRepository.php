<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\HeatingProfile;
use App\Entity\HeatingSchedule;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Heizprofile.
 *
 * @extends ServiceEntityRepository<HeatingProfile>
 */
class HeatingProfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HeatingProfile::class);
    }

    /**
     * @return list<HeatingProfile>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['name' => 'ASC']);
    }

    /**
     * Das Profil, das diesen Plan trägt.
     *
     * Mehrere Profile können denselben Plan verwenden; dann steht hier das erste. Für die
     * Auskunft „welches Profil gilt hier" genügt das — die Umschaltpunkte sind dieselben.
     */
    public function findForSchedule(HeatingSchedule $schedule): ?HeatingProfile
    {
        return $this->findOneBy(['schedule' => $schedule], ['name' => 'ASC']);
    }

    public function save(HeatingProfile $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(HeatingProfile $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
