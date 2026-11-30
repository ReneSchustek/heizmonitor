<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\NotificationChannel;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die eingerichteten Versandwege.
 *
 * @extends ServiceEntityRepository<NotificationChannel>
 */
class NotificationChannelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NotificationChannel::class);
    }

    /**
     * @return list<NotificationChannel>
     */
    public function findForProperty(Property $property): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.property = :property')
            ->setParameter('property', $property)
            ->orderBy('c.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function save(NotificationChannel $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(NotificationChannel $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
