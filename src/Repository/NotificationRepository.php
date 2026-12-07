<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\NotificationRule;
use App\Entity\Property;
use App\Enum\NotificationState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die Warteschlange des Versands.
 *
 * Sie ist einsehbar, weil man sehen können muss, dass etwas hängt. Eine Nachricht, die
 * nicht ankommt, meldet sich nicht von selbst.
 *
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    /**
     * So viele Nachrichten trägt eine Seite der Warteschlange.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    public const int PAGE_SIZE = 25;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /**
     * Was jetzt hinausgehen soll — die Ältesten zuerst.
     *
     * @return list<Notification>
     */
    public function findDue(\DateTimeImmutable $moment, int $limit = 50): array
    {
        return $this->createQueryBuilder('n')
            ->addSelect('channel')
            ->join('n.channel', 'channel')
            ->andWhere('n.state IN (:states)')
            ->andWhere('n.earliestAt <= :moment')
            ->andWhere('channel.active = true')
            ->setParameter('states', [NotificationState::Pending, NotificationState::Sending])
            ->setParameter('moment', $moment, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('n.earliestAt', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Eine noch wartende Nachricht derselben Regel auf demselben Weg.
     *
     * Sie ist der Sammelbehälter des Zusammenfassungsfensters: Ein zweiter Befund geht in
     * sie hinein, statt eine zweite Nachricht zu erzeugen.
     *
     * Nur eine, die noch wartet. Eine bereits fällige Nachricht — und das ist jede
     * kritische — kann jeden Augenblick hinausgehen; in sie noch etwas hineinzuschreiben
     * hieße, einen Text zu ändern, der vielleicht schon unterwegs ist.
     */
    public function findCollecting(
        NotificationRule $rule,
        NotificationChannel $channel,
        \DateTimeImmutable $since,
        \DateTimeImmutable $moment,
    ): ?Notification {
        return $this->createQueryBuilder('n')
            ->andWhere('n.rule = :rule')
            ->andWhere('n.channel = :channel')
            ->andWhere('n.state = :state')
            ->andWhere('n.createdAt >= :since')
            ->andWhere('n.earliestAt > :moment')
            ->setParameter('rule', $rule)
            ->setParameter('channel', $channel)
            ->setParameter('state', NotificationState::Pending)
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('moment', $moment, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('n.createdAt', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Ob dieselbe Meldung auf diesem Weg innerhalb der Sperrfrist schon entstand.
     *
     * Geprüft wird über den Abdruck und nicht über den Text: Ein Text, der die Dauer nennt,
     * ändert sich mit jeder Minute, und dann griffe keine Sperre.
     */
    public function existsSince(
        NotificationChannel $channel,
        string $fingerprint,
        \DateTimeImmutable $since,
    ): bool {
        $count = (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('n.channel = :channel')
            ->andWhere('(n.fingerprint = :fingerprint OR n.absorbed LIKE :absorbed)')
            ->andWhere('n.createdAt >= :since')
            ->setParameter('channel', $channel)
            ->setParameter('fingerprint', $fingerprint)
            ->setParameter('absorbed', '%'.$fingerprint.'%')
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    /**
     * Die Warteschlange eines Objekts für die Oberfläche.
     *
     * @return list<Notification>
     */
    public function findForProperty(Property $property, ?NotificationState $state = null, int $page = 1): array
    {
        $builder = $this->queueOf($property, $state)
            ->addSelect('channel')
            ->join('n.channel', 'channel')
            ->orderBy('n.createdAt', \SortDirection::Descending)
            ->addOrderBy('n.id', \SortDirection::Descending)
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)
            ->setMaxResults(self::PAGE_SIZE);

        return $builder->getQuery()->getResult();
    }

    /**
     * Wie viele Nachrichten der Filter trifft — die Grundlage der Blätterung.
     */
    public function countForProperty(Property $property, ?NotificationState $state = null): int
    {
        return (int) $this->queueOf($property, $state)
            ->select('COUNT(n.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Die Warteschlange eines Objekts, wahlweise auf einen Zustand eingeengt. Zählen und
     * Auflisten fragen dasselbe — zwei Bedingungen nebeneinander liefen auseinander, und
     * die Seitenzahl stimmte dann nicht mehr zur Liste.
     */
    private function queueOf(Property $property, ?NotificationState $state): QueryBuilder
    {
        $builder = $this->createQueryBuilder('n')
            ->andWhere('n.property = :property')
            ->setParameter('property', $property);

        if (null !== $state) {
            $builder = $builder->andWhere('n.state = :state')->setParameter('state', $state);
        }

        return $builder;
    }

    public function countByState(Property $property, NotificationState $state): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('n.property = :property')
            ->andWhere('n.state = :state')
            ->setParameter('property', $property)
            ->setParameter('state', $state)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function save(Notification $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }
}
