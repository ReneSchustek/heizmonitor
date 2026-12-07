<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuditLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Lesender Zugriff auf das Änderungsprotokoll.
 *
 * Es gibt hier bewusst kein `save()` und kein `remove()`: Einträge entstehen im Listener
 * und verschwinden nie. Ein Repository, das das Löschen anbietet, lädt dazu ein.
 *
 * @extends ServiceEntityRepository<AuditLog>
 */
class AuditLogRepository extends ServiceEntityRepository
{
    /**
     * Wie viele Einträge eine Seite trägt. Das Protokoll wächst unbegrenzt.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    public const int PAGE_SIZE = 50;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    /**
     * @return list<AuditLog>
     */
    public function findPage(AuditLogFilter $filter, int $page): array
    {
        /** @var list<AuditLog> $entries */
        $entries = $this->filtered($filter)
            ->orderBy('l.occurredAt', \SortDirection::Descending)
            ->addOrderBy('l.id', \SortDirection::Descending)
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)
            ->setMaxResults(self::PAGE_SIZE)
            ->getQuery()
            ->getResult();

        return $entries;
    }

    public function countMatching(AuditLogFilter $filter): int
    {
        return (int) $this->filtered($filter)
            ->select('COUNT(l.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Die Objektarten, zu denen es überhaupt Einträge gibt — der Filter bietet damit nur
     * an, was auch etwas findet.
     *
     * @return list<string>
     */
    public function subjectTypes(): array
    {
        $rows = $this->createQueryBuilder('l')
            ->select('DISTINCT l.subjectType')
            ->orderBy('l.subjectType', \SortDirection::Ascending)
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(static fn (array $row): string => (string) $row['subjectType'], $rows));
    }

    /**
     * @return list<string>
     */
    public function actors(): array
    {
        $rows = $this->createQueryBuilder('l')
            ->select('DISTINCT l.actorLabel')
            ->where('l.actorLabel IS NOT NULL')
            ->orderBy('l.actorLabel', \SortDirection::Ascending)
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(static fn (array $row): string => (string) $row['actorLabel'], $rows));
    }

    private function filtered(AuditLogFilter $filter): QueryBuilder
    {
        $builder = $this->createQueryBuilder('l');

        if (null !== $filter->from) {
            $builder->andWhere('l.occurredAt >= :from')
                ->setParameter('from', $filter->from, Types::DATETIMETZ_IMMUTABLE);
        }

        if (null !== $filter->until) {
            $builder->andWhere('l.occurredAt <= :until')
                ->setParameter('until', $filter->until, Types::DATETIMETZ_IMMUTABLE);
        }

        if (null !== $filter->actor) {
            $builder->andWhere('l.actorLabel = :actor')->setParameter('actor', $filter->actor);
        }

        if (null !== $filter->subjectType) {
            $builder->andWhere('l.subjectType = :subjectType')->setParameter('subjectType', $filter->subjectType);
        }

        return $builder;
    }

    /**
     * Nimmt einem gelöschten Konto seinen Namen. Die Einträge bleiben: Als Urheber steht nur
     * noch die Kennung da, und an den Änderungen des Kontos selbst nur, welche Felder es waren.
     *
     * Der einzige Weg, auf dem ein Eintrag nachträglich verändert wird.
     */
    public function anonymize(int $userId): void
    {
        $database = $this->getEntityManager()->getConnection();

        $database->executeStatement(
            'UPDATE app_audit_log SET actor_label = :label WHERE actor_id = :id',
            ['label' => '#'.$userId, 'id' => $userId],
        );
        $database->executeStatement(
            "UPDATE app_audit_log SET changes = (
                SELECT COALESCE(json_object_agg(field.key, json_build_object('old', '***', 'new', '***')), '{}')
                FROM json_each(app_audit_log.changes) AS field
             )
             WHERE subject_type = 'user' AND subject_id = :id",
            ['id' => (string) $userId],
        );
    }
}
