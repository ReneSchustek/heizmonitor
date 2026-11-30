<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Räume eines Objekts, in der selbst gewählten Reihenfolge.
 *
 * @extends ServiceEntityRepository<Room>
 */
class RoomRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Room::class);
    }

    /**
     * @return list<Room>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['position' => 'ASC', 'name' => 'ASC']);
    }

    /**
     * Was in der Gegenwart gezeigt wird. Deaktivierte Räume gehören in Auswertungen der
     * Vergangenheit, nicht in die Übersicht von heute.
     *
     * @return list<Room>
     */
    public function findActiveFor(Property $property): array
    {
        return $this->findBy(['property' => $property, 'active' => true], ['position' => 'ASC', 'name' => 'ASC']);
    }

    /**
     * @return list<Room>
     */
    public function findForUnit(Unit $unit): array
    {
        return $this->findBy(['unit' => $unit], ['position' => 'ASC', 'name' => 'ASC']);
    }

    public function countForUnit(Unit $unit): int
    {
        return $this->count(['unit' => $unit]);
    }

    public function countFor(Property $property): int
    {
        return $this->count(['property' => $property]);
    }

    /**
     * Die nächste freie Stelle in der Reihenfolge einer Einheit. Ein neuer Raum landet
     * hinten und nicht an einer zufälligen Stelle.
     */
    public function nextPosition(Unit $unit): int
    {
        $highest = $this->createQueryBuilder('r')
            ->select('MAX(r.position)')
            ->where('r.unit = :unit')
            ->setParameter('unit', $unit)
            ->getQuery()
            ->getSingleScalarResult();

        return null === $highest ? 0 : (int) $highest + 1;
    }

    /**
     * Schreibt eine ganze Reihenfolge in einem Zug. Ein Schreibvorgang je Raum wäre eine
     * Datenbankrunde je Zeile — und beim Ziehen von zwölf Räumen zwölf davon.
     *
     * @param list<Room> $rooms
     */
    public function saveOrder(array $rooms): void
    {
        $manager = $this->getEntityManager();

        array_walk($rooms, static function (Room $room) use ($manager): void {
            $manager->persist($room);
        });

        $manager->flush();
    }

    public function save(Room $room): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($room);
        $manager->flush();
    }

    public function remove(Room $room): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($room);
        $manager->flush();
    }
}
