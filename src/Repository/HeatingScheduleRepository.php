<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\HeatingSchedule;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Zeitpläne.
 *
 * @extends ServiceEntityRepository<HeatingSchedule>
 */
class HeatingScheduleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HeatingSchedule::class);
    }

    /**
     * @return list<HeatingSchedule>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['name' => 'ASC']);
    }

    /**
     * Die laufenden Pläne eines Objekts. Ein angehaltener bleibt vollständig erhalten und
     * bleibt hier trotzdem außen vor: Er soll ja nicht schalten.
     *
     * @return list<HeatingSchedule>
     */
    public function findActiveFor(Property $property): array
    {
        return $this->findBy(['property' => $property, 'active' => true], ['name' => 'ASC']);
    }

    /**
     * Alle laufenden Pläne, über alle Objekte — der Einstieg des Umschaltlaufs.
     *
     * @return list<HeatingSchedule>
     */
    public function findActive(): array
    {
        return $this->findBy(['active' => true], ['name' => 'ASC']);
    }

    public function save(HeatingSchedule $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(HeatingSchedule $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
