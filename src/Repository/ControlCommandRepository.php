<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\SmartHomeDevice;
use App\Enum\ControlCommandState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die einzelnen Steuerbefehle.
 *
 * @extends ServiceEntityRepository<ControlCommand>
 */
class ControlCommandRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ControlCommand::class);
    }

    /**
     * Wie eine Gruppe ausgegangen ist: erfolgreiche und gescheiterte Befehle.
     *
     * @return array{successful: int, failed: int, open: int}
     */
    public function outcomeOf(ControlCommandGroup $group): array
    {
        /** @var list<array{state: ControlCommandState, anzahl: int}> $rows */
        $rows = $this->createQueryBuilder('c')
            ->select('c.state AS state', 'COUNT(c.id) AS anzahl')
            ->andWhere('c.group = :group')
            ->setParameter('group', $group)
            ->groupBy('c.state')
            ->getQuery()
            ->getResult();

        $outcome = ['successful' => 0, 'failed' => 0, 'open' => 0];

        foreach ($rows as $row) {
            // Ein abgebrochener Befehl hat sein Ziel nicht erreicht und zählt als gescheitert;
            // offen bleibt, was noch wartet oder läuft.
            $bucket = match ($row['state']) {
                ControlCommandState::Success => 'successful',
                ControlCommandState::Failed, ControlCommandState::Cancelled => 'failed',
                default => 'open',
            };

            $outcome[$bucket] += (int) $row['anzahl'];
        }

        return $outcome;
    }

    /**
     * Ob für ein Gerät noch ein Befehl wartet oder läuft. Ein zweiter Befehl daneben
     * überholte den ersten.
     */
    public function hasOpenFor(SmartHomeDevice $device): bool
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.device = :device')
            ->andWhere('c.state IN (:open)')
            ->setParameter('device', $device)
            ->setParameter('open', [ControlCommandState::Pending->value, ControlCommandState::Running->value])
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function save(ControlCommand $command): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($command);
        $manager->flush();
    }
}
