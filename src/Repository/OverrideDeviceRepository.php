<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OverrideDevice;
use App\Entity\Room;
use App\Enum\OverrideState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die betroffenen Geräte einer Auszeit samt gemerktem Vorzustand.
 *
 * @extends ServiceEntityRepository<OverrideDevice>
 */
class OverrideDeviceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OverrideDevice::class);
    }

    /**
     * Die laufenden Abweichungen eines Zimmers — die Auskunft, die am Raum steht.
     *
     * @return list<OverrideDevice>
     */
    public function findDeviatingForRoom(Room $room): array
    {
        return $this->createQueryBuilder('a')
            ->join('a.override', 'o')
            ->join('a.device', 'd')
            ->andWhere('d.room = :room')
            ->andWhere('o.state IN (:deviating)')
            ->setParameter('room', $room)
            ->setParameter('deviating', [
                OverrideState::Active->value,
                OverrideState::Restoring->value,
                OverrideState::Failed->value,
            ])
            ->orderBy('o.endsAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function save(OverrideDevice $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }
}
