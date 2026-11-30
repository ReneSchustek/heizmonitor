<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\Room;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die dokumentierten Gerätewechsel.
 *
 * @extends ServiceEntityRepository<DeviceHistory>
 */
class DeviceHistoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DeviceHistory::class);
    }

    /**
     * @return list<DeviceHistory>
     */
    public function findForUnit(Unit $unit): array
    {
        return $this->withDevices()
            ->andWhere('removed.unit = :unit')
            ->setParameter('unit', $unit)
            ->addOrderBy('h.changedOn', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<DeviceHistory>
     */
    public function findForRoom(Room $room): array
    {
        return $this->withDevices()
            ->andWhere('h.room = :room')
            ->setParameter('room', $room)
            ->addOrderBy('h.changedOn', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function countForDevice(MeterDevice $device): int
    {
        return (int) $this->createQueryBuilder('h')
            ->select('COUNT(h.id)')
            ->andWhere('(h.removedDevice = :device OR h.installedDevice = :device)')
            ->setParameter('device', $device)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function save(DeviceHistory $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(DeviceHistory $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }

    private function withDevices(): QueryBuilder
    {
        return $this->createQueryBuilder('h')
            ->addSelect('removed', 'installed')
            ->join('h.removedDevice', 'removed')
            ->join('h.installedDevice', 'installed');
    }
}
