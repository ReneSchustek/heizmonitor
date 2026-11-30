<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ExportJob;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Ausgabeläufe.
 *
 * @extends ServiceEntityRepository<ExportJob>
 */
class ExportJobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExportJob::class);
    }

    /**
     * Die Läufe eines Objekts, die jüngsten zuerst.
     *
     * @return list<ExportJob>
     */
    public function findForProperty(Property $property, int $limit = 50): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.property = :property')
            ->setParameter('property', $property)
            ->orderBy('e.createdAt', \SortDirection::Descending)
            ->addOrderBy('e.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(ExportJob $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(ExportJob $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
