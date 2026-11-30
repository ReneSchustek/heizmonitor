<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DeviceRoomAssignment;
use App\Entity\SmartHomeDevice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Zuordnungen von Geräten zu Räumen über die Zeit.
 *
 * @extends ServiceEntityRepository<DeviceRoomAssignment>
 */
class DeviceRoomAssignmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DeviceRoomAssignment::class);
    }

    /**
     * Der gegenwärtige Zeitraum eines Geräts, sofern es einem Raum zugeordnet ist.
     */
    public function openFor(SmartHomeDevice $device): ?DeviceRoomAssignment
    {
        return $this->findOneBy(['device' => $device, 'validUntil' => null]);
    }

    /**
     * Der Zeitraum, der einen Zeitpunkt einschließt — die Zuordnung von damals.
     */
    public function at(SmartHomeDevice $device, \DateTimeImmutable $moment): ?DeviceRoomAssignment
    {
        $assignment = $this->createQueryBuilder('a')
            ->andWhere('a.device = :device')
            ->andWhere('a.validFrom <= :moment')
            ->andWhere('(a.validUntil IS NULL OR a.validUntil > :moment)')
            ->setParameter('device', $device)
            ->setParameter('moment', $moment, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('a.validFrom', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $assignment instanceof DeviceRoomAssignment ? $assignment : null;
    }

    /**
     * @return list<DeviceRoomAssignment>
     */
    public function historyOf(SmartHomeDevice $device): array
    {
        return $this->findBy(['device' => $device], ['validFrom' => 'ASC']);
    }
}
