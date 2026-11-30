<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Ablesungen einer Abrechnungsperiode.
 *
 * Gerät und Raum werden mitgeladen. Die Summenbildung fragt jede Ablesung nach ihrem
 * Raum und ihrer Geräteart; ohne den Verbund entstünde je Ablesung eine eigene Abfrage.
 *
 * @extends ServiceEntityRepository<MeterReading>
 */
class MeterReadingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MeterReading::class);
    }

    /**
     * @return list<MeterReading>
     */
    public function findForPeriod(BillingPeriod $period): array
    {
        return $this->withDevice()
            ->andWhere('r.period = :period')
            ->setParameter('period', $period)
            ->addOrderBy('d.number', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Alle Ablesungen einer Einheit über alle Perioden.
     *
     * Das ist die eine Abfrage hinter der Vergleichstabelle. Eine je Zelle ergäbe bei zwölf
     * Räumen und fünf Abrechnungsjahren sechzig Abfragen für eine Seite.
     *
     * @return list<MeterReading>
     */
    public function findForUnit(Unit $unit): array
    {
        return $this->withDevice()
            ->andWhere('d.unit = :unit')
            ->setParameter('unit', $unit)
            ->addOrderBy('p.startsOn', \SortDirection::Ascending)
            ->addOrderBy('d.number', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die Ablesungen eines Raums über alle Perioden — die Grundlage des Jahresvergleichs.
     *
     * @return list<MeterReading>
     */
    public function findForRoom(Room $room): array
    {
        return $this->withDevice()
            ->andWhere('d.room = :room')
            ->setParameter('room', $room)
            ->addOrderBy('p.startsOn', \SortDirection::Ascending)
            ->addOrderBy('d.number', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findForDeviceAndPeriod(MeterDevice $device, BillingPeriod $period): ?MeterReading
    {
        return $this->findOneBy(['device' => $device, 'period' => $period]);
    }

    public function countForDevice(MeterDevice $device): int
    {
        return $this->count(['device' => $device]);
    }

    public function save(MeterReading $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(MeterReading $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }

    private function withDevice(): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->addSelect('d', 'p', 'room')
            ->join('r.device', 'd')
            ->join('r.period', 'p')
            ->leftJoin('d.room', 'room');
    }
}
