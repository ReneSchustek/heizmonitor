<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Property;
use App\Entity\Webhook;
use App\Enum\WebhookEvent;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die eingerichteten Ziele.
 *
 * @extends ServiceEntityRepository<Webhook>
 */
class WebhookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Webhook::class);
    }

    /**
     * @return list<Webhook>
     */
    public function findForProperty(Property $property): array
    {
        return $this->createQueryBuilder('w')
            ->andWhere('w.property = :property')
            ->setParameter('property', $property)
            ->orderBy('w.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die aktiven Ziele eines Objekts, die dieses Ereignis abonniert haben.
     *
     * Gefiltert wird in PHP und nicht in der Abfrage: Die Liste der Ereignisse steht als
     * JSON-Feld, und eine Abfrage darauf wäre je Datenbank eine andere. Ziele gibt es je
     * Haushalt eine Handvoll, nicht Tausende.
     *
     * @return list<Webhook>
     */
    public function findListeningTo(Property $property, WebhookEvent $event): array
    {
        return array_values(array_filter(
            $this->findForProperty($property),
            static fn (Webhook $webhook): bool => $webhook->isActive() && $webhook->subscribesTo($event),
        ));
    }

    public function save(Webhook $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(Webhook $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
