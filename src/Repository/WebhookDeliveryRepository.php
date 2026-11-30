<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Webhook;
use App\Entity\WebhookDelivery;
use App\Enum\WebhookDeliveryState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Warteschlange und der Fehlerkorb der Zustellungen.
 *
 * Sie ist einsehbar, weil man sehen können muss, dass etwas hängt. Ein Aufruf, der nicht
 * ankommt, meldet sich nicht von selbst.
 *
 * @extends ServiceEntityRepository<WebhookDelivery>
 */
class WebhookDeliveryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WebhookDelivery::class);
    }

    /**
     * Was jetzt hinausgehen soll — die Ältesten zuerst.
     *
     * @return list<WebhookDelivery>
     */
    public function findDue(\DateTimeImmutable $moment, int $limit = 50): array
    {
        return $this->createQueryBuilder('d')
            ->addSelect('webhook')
            ->join('d.webhook', 'webhook')
            ->andWhere('d.state = :state')
            ->andWhere('d.earliestAt <= :moment')
            ->andWhere('webhook.active = true')
            ->setParameter('state', WebhookDeliveryState::Pending)
            ->setParameter('moment', $moment, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('d.earliestAt', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Die letzten Zustellungen eines Ziels — die jüngsten zuerst.
     *
     * @return list<WebhookDelivery>
     */
    public function findForWebhook(Webhook $webhook, int $limit = 50): array
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.webhook = :webhook')
            ->setParameter('webhook', $webhook)
            ->orderBy('d.createdAt', \SortDirection::Descending)
            ->addOrderBy('d.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(WebhookDelivery $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    /**
     * @param list<WebhookDelivery> $entities
     */
    public function saveAll(array $entities): void
    {
        if ([] === $entities) {
            return;
        }

        $manager = $this->getEntityManager();

        // Ein Schreibvorgang für den ganzen Stapel: Ein `flush()` je Zustellung wäre bei
        // einem Dutzend Zielen eine Datenbankrunde je Ziel.
        array_walk($entities, static function (WebhookDelivery $entity) use ($manager): void {
            $manager->persist($entity);
        });

        $manager->flush();
    }
}
