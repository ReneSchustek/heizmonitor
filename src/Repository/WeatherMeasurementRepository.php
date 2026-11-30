<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Property;
use App\Entity\WeatherMeasurement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Tageswerte des Wetters.
 *
 * Ein Tag wird genau einmal geführt. Die Abfragen hier holen deshalb je Objekt und Tag
 * höchstens einen Satz; die Eindeutigkeit selbst hält die Datenbank.
 *
 * @extends ServiceEntityRepository<WeatherMeasurement>
 */
class WeatherMeasurementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WeatherMeasurement::class);
    }

    public function findDay(Property $property, \DateTimeImmutable $day): ?WeatherMeasurement
    {
        return $this->findOneBy(['property' => $property, 'day' => $day->setTime(0, 0)]);
    }

    /**
     * Die Tage eines Zeitraums, beide Randtage eingeschlossen.
     *
     * @return list<WeatherMeasurement>
     */
    public function findBetween(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('w')
            ->andWhere('w.property = :property')
            ->andWhere('w.day >= :from')
            ->andWhere('w.day <= :until')
            ->setParameter('property', $property)
            ->setParameter('from', $from->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->setParameter('until', $until->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->addOrderBy('w.day', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Der jüngste erfasste Tag — der Anhalt dafür, was noch fehlt.
     */
    public function findLatest(Property $property): ?WeatherMeasurement
    {
        return $this->createQueryBuilder('w')
            ->andWhere('w.property = :property')
            ->setParameter('property', $property)
            ->addOrderBy('w.day', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countFor(Property $property): int
    {
        return $this->count(['property' => $property]);
    }

    /**
     * Sichert einen Lauf in einem Schreibvorgang.
     *
     * Ein Nachladen über ein Jahr schreibt dreihundertfünfundsechzig Tage; je Tag eine Runde
     * zur Datenbank wären dreihundertfünfundsechzig Runden zu viel.
     *
     * @param list<WeatherMeasurement> $days
     */
    public function saveAll(array $days): void
    {
        $manager = $this->getEntityManager();

        array_walk($days, static function (WeatherMeasurement $day) use ($manager): void {
            $manager->persist($day);
        });

        $manager->flush();
    }
}
