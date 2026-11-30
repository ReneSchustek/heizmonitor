<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BillingPeriod;
use App\Entity\PropertyBilling;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Summen der Liegenschaft je Abrechnungsperiode.
 *
 * @extends ServiceEntityRepository<PropertyBilling>
 */
class PropertyBillingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PropertyBilling::class);
    }

    public function findForPeriod(BillingPeriod $period): ?PropertyBilling
    {
        return $this->findOneBy(['period' => $period]);
    }

    /**
     * Alle Summen einer Einheit, in Zeitrichtung — die eine Abfrage hinter dem Verlauf.
     *
     * @return list<PropertyBilling>
     */
    public function findForUnit(Unit $unit): array
    {
        return $this->createQueryBuilder('b')
            ->addSelect('p')
            ->join('b.period', 'p')
            ->andWhere('p.unit = :unit')
            ->setParameter('unit', $unit)
            ->addOrderBy('p.startsOn', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function save(PropertyBilling $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(PropertyBilling $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
