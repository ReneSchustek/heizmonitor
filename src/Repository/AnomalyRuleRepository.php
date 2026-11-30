<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AnomalyRule;
use App\Entity\Property;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die abweichenden Regeln eines Objekts.
 *
 * Ohne Zeile gilt die Vorgabe. Diese Tabelle führt Ausnahmen, keine Vollständigkeit;
 * für jede Art eine Zeile anzulegen, nur damit sie da ist, hieße Zeilen zu pflegen, die
 * nichts sagen.
 *
 * @extends ServiceEntityRepository<AnomalyRule>
 */
class AnomalyRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AnomalyRule::class);
    }

    /**
     * Alle Regeln eines Objekts — die eine Abfrage hinter einem Prüflauf.
     *
     * @return list<AnomalyRule>
     */
    public function findForProperty(Property $property): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('room', 'device')
            ->leftJoin('r.room', 'room')
            ->leftJoin('r.device', 'device')
            ->andWhere('r.property = :property')
            ->setParameter('property', $property)
            ->getQuery()
            ->getResult();
    }

    public function save(AnomalyRule $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(AnomalyRule $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
