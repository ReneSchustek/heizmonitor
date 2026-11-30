<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die übernommenen Geräte.
 *
 * @extends ServiceEntityRepository<SmartHomeDevice>
 */
class SmartHomeDeviceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SmartHomeDevice::class);
    }

    /**
     * @return list<SmartHomeDevice>
     */
    public function findFor(SmartHomeConnection $connection): array
    {
        return $this->findBy(['connection' => $connection], ['name' => 'ASC']);
    }

    /**
     * Die Geräte einer Verbindung, nach ihrer Kennung bei der Anlage abgelegt.
     *
     * Genau so werden sie gebraucht, wo Gemeldetes mit Übernommenem verglichen wird —
     * bei der Suche und beim Abgleich. Hier steht die Schleife einmal statt an beiden Stellen.
     *
     * @return array<string, SmartHomeDevice>
     */
    public function findForByExternalId(SmartHomeConnection $connection): array
    {
        $known = [];

        foreach ($this->findFor($connection) as $device) {
            $known[$device->getExternalId()] = $device;
        }

        return $known;
    }

    /**
     * Alle Geräte eines Objekts, über sämtliche Verbindungen hinweg.
     *
     * @return list<SmartHomeDevice>
     */
    public function findForProperty(Property $property): array
    {
        /** @var list<SmartHomeDevice> $devices */
        $devices = $this->createQueryBuilder('d')
            ->join('d.connection', 'c')
            ->andWhere('c.property = :property')
            ->setParameter('property', $property)
            ->orderBy('d.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $devices;
    }

    /**
     * Die Geräte eines Objekts, die in Betrieb sind und eine Fähigkeit haben — als Abfrage,
     * damit ein Formular sie als Auswahl übernehmen kann.
     */
    public function capableQuery(Property $property, Capability $capability): QueryBuilder
    {
        return $this->createQueryBuilder('d')
            ->join('d.connection', 'c')
            ->join('d.capabilities', 'k')
            ->andWhere('c.property = :property')
            ->andWhere('d.active = true')
            ->andWhere('k.capability = :capability')
            ->setParameter('property', $property)
            ->setParameter('capability', $capability->value)
            ->orderBy('d.name', \SortDirection::Ascending);
    }

    /**
     * @return list<SmartHomeDevice>
     */
    public function findCapableFor(Property $property, Capability $capability): array
    {
        /** @var list<SmartHomeDevice> $devices */
        $devices = $this->capableQuery($property, $capability)->getQuery()->getResult();

        return $devices;
    }

    /**
     * Die Geräte eines Raums. Mehrere Thermostate im selben Raum sind ausdrücklich erlaubt.
     *
     * @return list<SmartHomeDevice>
     */
    public function findForRoom(Room $room): array
    {
        return $this->findBy(['room' => $room], ['name' => 'ASC']);
    }

    /**
     * Das Gerät zu einer Kennung — je Verbindung, nicht global.
     */
    public function findOneFor(SmartHomeConnection $connection, string $externalId): ?SmartHomeDevice
    {
        return $this->findOneBy(['connection' => $connection, 'externalId' => $externalId]);
    }

    public function save(SmartHomeDevice $device): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($device);
        $manager->flush();
    }

    /**
     * @param list<SmartHomeDevice> $devices
     */
    public function saveAll(array $devices): void
    {
        $manager = $this->getEntityManager();

        array_walk($devices, static function (SmartHomeDevice $device) use ($manager): void {
            $manager->persist($device);
        });

        $manager->flush();
    }
}
