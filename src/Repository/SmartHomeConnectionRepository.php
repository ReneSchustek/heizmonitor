<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Enum\ConnectionState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Verbindungen eines Objekts.
 *
 * @extends ServiceEntityRepository<SmartHomeConnection>
 */
class SmartHomeConnectionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SmartHomeConnection::class);
    }

    /**
     * @return list<SmartHomeConnection>
     */
    public function findFor(Property $property): array
    {
        return $this->findBy(['property' => $property], ['name' => 'ASC']);
    }

    /**
     * Was abgefragt werden soll: aktiv und nicht im Fehlerzustand.
     *
     * @return list<SmartHomeConnection>
     */
    public function findPollable(Property $property): array
    {
        return array_values(array_filter(
            $this->findFor($property),
            static fn (SmartHomeConnection $connection): bool => $connection->shouldBePolled(),
        ));
    }

    /**
     * Was jetzt abgefragt gehört: aktiv, nicht gestört und fällig.
     *
     * Gefiltert wird in der Datenbank und nicht im Programm: Bei zwanzig Verbindungen ist
     * das gleich, bei zweihundert nicht mehr.
     *
     * @return list<SmartHomeConnection>
     */
    public function findDue(\DateTimeImmutable $moment): array
    {
        /** @var list<SmartHomeConnection> $due */
        $due = $this->createQueryBuilder('c')
            ->andWhere('c.active = true')
            ->andWhere('c.state != :error')
            ->andWhere('(c.nextPollAt IS NULL OR c.nextPollAt <= :moment)')
            ->setParameter('error', ConnectionState::Error)
            ->setParameter('moment', $moment, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('c.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $due;
    }

    public function save(SmartHomeConnection $connection): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($connection);
        $manager->flush();
    }

    public function remove(SmartHomeConnection $connection): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($connection);
        $manager->flush();
    }
}
