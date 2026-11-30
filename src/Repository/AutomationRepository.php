<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Automation;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Automationen eines Objekts.
 *
 * @extends ServiceEntityRepository<Automation>
 */
class AutomationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Automation::class);
    }

    /**
     * Alle Automationen eines Objekts, samt Bedingungen und Aktionen.
     *
     * @return list<Automation>
     */
    public function findForProperty(Property $property): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('conditions', 'actions')
            ->leftJoin('a.conditions', 'conditions')
            ->leftJoin('a.actions', 'actions')
            ->andWhere('a.property = :property')
            ->setParameter('property', $property)
            ->orderBy('a.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die eingeschalteten Automationen — der Bestand eines Laufs.
     *
     * @return list<Automation>
     */
    public function findActiveFor(Property $property): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('conditions', 'actions')
            ->leftJoin('a.conditions', 'conditions')
            ->leftJoin('a.actions', 'actions')
            ->andWhere('a.property = :property')
            ->andWhere('a.active = true')
            ->setParameter('property', $property)
            ->orderBy('a.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function save(Automation $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(Automation $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
