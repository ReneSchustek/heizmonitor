<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Payment;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Abschlagssätze einer Einheit.
 *
 * Die Reihe wird nach Gültigkeit gelesen, nicht nach Anlagedatum. Wer einen Satz
 * nachträgt, der weiter zurückreicht, soll ihn an seiner Stelle in der Reihe finden.
 *
 * @extends ServiceEntityRepository<Payment>
 */
class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    /**
     * Die ganze Reihe, älteste zuerst.
     *
     * @return list<Payment>
     */
    public function findForUnit(Unit $unit): array
    {
        return $this->findBy(['unit' => $unit], ['validFrom' => 'ASC']);
    }

    /**
     * Der Satz, der an diesem Tag galt. `null` heißt: für diesen Tag ist keiner erfasst.
     */
    public function findCoveringDay(Unit $unit, \DateTimeImmutable $day): ?Payment
    {
        $found = $this->createQueryBuilder('p')
            ->andWhere('p.unit = :unit')
            ->andWhere('p.validFrom <= :day')
            ->andWhere('p.validUntil IS NULL OR p.validUntil >= :day')
            ->setParameter('unit', $unit)
            ->setParameter('day', $day->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->orderBy('p.validFrom', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return $found[0] ?? null;
    }

    /**
     * Der Satz, der bis heute offen ist — der, den eine Änderung beendet.
     */
    public function findOpenFor(Unit $unit): ?Payment
    {
        $found = $this->createQueryBuilder('p')
            ->andWhere('p.unit = :unit')
            ->andWhere('p.validUntil IS NULL')
            ->setParameter('unit', $unit)
            ->orderBy('p.validFrom', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return $found[0] ?? null;
    }

    public function save(Payment $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(Payment $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
