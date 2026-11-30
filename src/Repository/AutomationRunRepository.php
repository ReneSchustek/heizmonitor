<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Automation;
use App\Entity\AutomationRun;
use App\Enum\AutomationOutcome;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Das Protokoll der Läufe.
 *
 * Es ist die Gegenleistung für die entfallene Bestätigung. Eine Automation greift ohne
 * Rückfrage ein; nachlesbar bleiben muss trotzdem, was aus welchem Grund geschah.
 *
 * @extends ServiceEntityRepository<AutomationRun>
 */
class AutomationRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AutomationRun::class);
    }

    /**
     * Wie oft diese Automation seit diesem Zeitpunkt ausgeführt hat.
     *
     * Gezählt werden nur Läufe, die tatsächlich eingegriffen haben: Ein Lauf, der an einer
     * Bedingung scheiterte, hat nichts verstellt und zählt auf keine Höchstzahl.
     */
    public function countExecutedSince(Automation $automation, \DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.automation = :automation')
            ->andWhere('r.ranAt >= :since')
            ->andWhere('r.outcome = :outcome')
            ->setParameter('automation', $automation)
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('outcome', AutomationOutcome::Executed)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Die jüngsten Läufe einer Automation.
     *
     * @return list<AutomationRun>
     */
    public function findForAutomation(Automation $automation, int $limit = 50): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.automation = :automation')
            ->setParameter('automation', $automation)
            ->orderBy('r.ranAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(AutomationRun $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }
}
