<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DashboardPreference;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Was an einem Datensatz hängt — bevor jemand versucht, ihn zu löschen.
 *
 * Ohne gepflegte Liste. Gefragt wird die Abbildung selbst: Jede Beziehung, die auf
 * diesen Datensatz zeigt, wird gezählt. Eine Liste im Programm müsste bei jedem neuen
 * Datentyp nachgezogen werden — und der Tag, an dem das jemand vergisst, ist der Tag, an
 * dem ein Raum mitsamt seiner Messreihe verschwindet.
 *
 * Die Datenbank weist ein solches Löschen ohnehin ab; die Fremdschlüssel stehen auf
 * `RESTRICT`. Diese Auskunft ist die freundliche Fassung derselben Regel: Sie sagt vorher,
 * was hängt, statt hinterher, dass es nicht ging.
 */
final readonly class StructureDependencies
{
    public function __construct(
        private EntityManagerInterface $manager,
    ) {
    }

    /**
     * @return array<string, int> Art des Abhängigen in Kleinschreibung, dazu die Anzahl —
     *                            nur was tatsächlich hängt
     */
    public function of(object $entity): array
    {
        $counts = [];

        foreach ($this->manager->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->getAssociationMappings() as $mapping) {
                // Die persönliche Ansicht eines Kontos geht mit; sie ließe sich sonst nirgends
                // entfernen und hielte das Objekt für immer fest.
                if (!$mapping->isToOneOwningSide() || $mapping->targetEntity !== $entity::class || DashboardPreference::class === $metadata->getName()) {
                    continue;
                }

                $count = $this->count($metadata->getName(), $mapping->fieldName, $entity);

                if ($count > 0) {
                    $counts[self::describe($metadata->getName())] = $count;
                }
            }
        }

        return $counts;
    }

    /**
     * @param class-string $class
     */
    private function count(string $class, string $field, object $entity): int
    {
        return (int) $this->manager->createQueryBuilder()
            ->select('COUNT(e.id)')
            ->from($class, 'e')
            ->where(\sprintf('e.%s = :entity', $field))
            ->setParameter('entity', $entity)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Der kurze Name der Art, so wie er als Übersetzungsschlüssel gebraucht wird.
     */
    private static function describe(string $class): string
    {
        $short = substr($class, (int) strrpos($class, '\\') + 1);

        return mb_strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $short));
    }
}
