<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MeterDevice;
use App\Entity\Room;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Erfassungsgeräte eines Objekts.
 *
 * @extends ServiceEntityRepository<MeterDevice>
 */
class MeterDeviceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MeterDevice::class);
    }

    /**
     * @return list<MeterDevice>
     */
    public function findForUnit(Unit $unit): array
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.unit = :unit')
            ->setParameter('unit', $unit)
            ->addOrderBy('d.installedOn', \SortDirection::Ascending)
            ->addOrderBy('d.number', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<MeterDevice>
     */
    public function findForRoom(Room $room): array
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.room = :room')
            ->setParameter('room', $room)
            ->addOrderBy('d.installedOn', \SortDirection::Ascending)
            ->addOrderBy('d.number', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findByNumber(Unit $unit, string $number): ?MeterDevice
    {
        return $this->findOneBy(['unit' => $unit, 'number' => $number]);
    }

    public function save(MeterDevice $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(MeterDevice $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
