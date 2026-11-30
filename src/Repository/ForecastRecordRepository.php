<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BillingPeriod;
use App\Entity\ForecastRecord;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\BillingPeriodState;
use App\Enum\ForecastCheckpoint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Das Prognosetagebuch.
 *
 * Es wird ergänzt, nicht gepflegt. Ein Eintrag hält fest, was ein Verfahren zu einem
 * Stand gesagt hat; ihn zu ändern hieße, die Bewertung zu beschönigen. Deshalb gibt es hier
 * kein Aktualisieren und kein Löschen einzelner Einträge — sie verschwinden nur mit ihrer
 * Periode.
 *
 * @extends ServiceEntityRepository<ForecastRecord>
 */
class ForecastRecordRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ForecastRecord::class);
    }

    /**
     * Alle Einträge zu den abgeschlossenen Perioden einer Einheit — die eine Abfrage hinter
     * der Bewertung.
     *
     * @return list<ForecastRecord>
     */
    public function findClosedForUnit(Unit $unit): array
    {
        return $this->createQueryBuilder('f')
            ->addSelect('p', 'room')
            ->join('f.period', 'p')
            ->leftJoin('f.room', 'room')
            ->andWhere('p.unit = :unit')
            ->andWhere('p.state = :closed')
            ->setParameter('unit', $unit)
            ->setParameter('closed', BillingPeriodState::Closed)
            ->addOrderBy('p.startsOn', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Ob dieser Stand für diesen Bereich schon festgehalten ist.
     *
     * Der Lauf schreibt je Prüfpunkt genau einmal mit. Ein zweiter Eintrag desselben
     * Punktes verschöbe später den Mittelwert der Bewertung.
     */
    public function hasCheckpoint(BillingPeriod $period, ?Room $room, ForecastCheckpoint $checkpoint): bool
    {
        $builder = $this->createQueryBuilder('f')
            ->select('COUNT(f.id)')
            ->andWhere('f.period = :period')
            ->andWhere('f.checkpoint = :checkpoint')
            ->setParameter('period', $period)
            ->setParameter('checkpoint', $checkpoint);

        $builder = $room instanceof Room
            ? $builder->andWhere('f.room = :room')->setParameter('room', $room)
            : $builder->andWhere('f.room IS NULL');

        return (int) $builder->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * Ein Schreibvorgang für den ganzen Lauf.
     *
     * Ein nächtlicher Lauf schreibt je Prüfpunkt eine Handvoll Einträge; je Eintrag eine
     * Runde zur Datenbank wäre eine Runde zu viel.
     *
     * @param list<ForecastRecord> $records
     */
    public function saveAll(array $records): void
    {
        $manager = $this->getEntityManager();

        array_walk($records, static function (ForecastRecord $record) use ($manager): void {
            $manager->persist($record);
        });

        $manager->flush();
    }
}
