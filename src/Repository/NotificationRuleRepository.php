<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\NotificationRule;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Regeln, die bestimmen, was worüber an wen geht.
 *
 * @extends ServiceEntityRepository<NotificationRule>
 */
class NotificationRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NotificationRule::class);
    }

    /**
     * Alle Regeln eines Objekts, samt ihren Wegen — eine Abfrage je Versandlauf.
     *
     * @return list<NotificationRule>
     */
    public function findForProperty(Property $property): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('channel')
            ->leftJoin('r.channels', 'channel')
            ->andWhere('r.property = :property')
            ->setParameter('property', $property)
            ->orderBy('r.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function save(NotificationRule $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(NotificationRule $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
