<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Attribute\Auditable;
use App\Entity\ApiToken;
use App\Entity\AuditLog;
use App\Entity\User;
use App\Enum\AuditAction;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Schreibt das Änderungsprotokoll — an einer Stelle, nicht an dreißig.
 *
 * Ein Protokoll, das jede Schreibstelle selbst füllt, ist genau so vollständig wie die
 * Aufmerksamkeit desjenigen, der die dreißigste Stelle geschrieben hat. Hier hängt es an
 * Doctrine: Was durch den Datenspeicher geht, geht durch diesen Listener.
 *
 * Zum Zeitpunkt des Schreibens. Was sich geändert hat, weiß nur `onFlush` — dort sind
 * die Änderungssätze noch da. Die Kennung einer neu angelegten Zeile vergibt hingegen
 * erst die Datenbank, und die steht erst danach fest. Gesammelt wird deshalb in `onFlush`,
 * geschrieben in `postFlush`. Wer Änderung und Eintrag in einer Transaktion braucht,
 * umschließt seine Änderung mit einer eigenen Transaktion: Dann liegen beide darin, und
 * ein Rückzug nimmt beide mit.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class AuditLogListener implements ResetInterface
{
    /** Was von einem verdeckten Feld im Protokoll steht: dass es sich geändert hat. */
    private const string HIDDEN = '***';

    /** @var list<array{entity: object, action: AuditAction, changes: array<string, array{old: string|null, new: string|null}>, auditable: Auditable}> */
    private array $pending = [];

    /** Verhindert, dass das Schreiben der Einträge sich selbst wieder auslöst. */
    private bool $writing = false;

    /** @var array<class-string, Auditable|false> */
    private array $known = [];

    public function __construct(
        private readonly Security $security,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Vergisst, was ein gescheiterter Schreibvorgang liegen gelassen hat.
     */
    public function reset(): void
    {
        $this->pending = [];
        $this->writing = false;
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->writing) {
            return;
        }

        $manager = $args->getObjectManager();
        $unitOfWork = $manager->getUnitOfWork();

        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            $this->remember($entity, AuditAction::Created, $this->valuesOf($manager->getClassMetadata($entity::class), $entity, isNew: true));
        }

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            $this->remember($entity, AuditAction::Updated, $this->changesOf($unitOfWork->getEntityChangeSet($entity)));
        }

        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            $this->remember($entity, AuditAction::Deleted, $this->valuesOf($manager->getClassMetadata($entity::class), $entity, isNew: false));
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->writing || [] === $this->pending) {
            return;
        }

        $pending = $this->pending;
        $this->pending = [];
        $this->writing = true;

        try {
            $manager = $args->getObjectManager();

            $entries = array_map(
                fn (array $entry): AuditLog => $this->describe($entry['entity'], $entry['action'], $entry['changes'], $entry['auditable']),
                $pending,
            );

            // Erst alle Einträge anmelden, dann einmal schreiben. Ein Schreibvorgang je
            // Eintrag wäre eine Datenbankrunde je geänderter Zeile.
            array_walk($entries, static function (AuditLog $entry) use ($manager): void {
                $manager->persist($entry);
            });

            $manager->flush();
        } finally {
            $this->writing = false;
        }
    }

    /**
     * @param array<string, array{old: string|null, new: string|null}> $changes
     */
    private function remember(object $entity, AuditAction $action, array $changes): void
    {
        $auditable = $this->auditable($entity::class);

        if (false === $auditable) {
            return;
        }

        foreach ($auditable->ignored as $field) {
            unset($changes[$field]);
        }

        // Bleibt nach dem Aussortieren nichts übrig, hat sich nichts geändert, wofür jemand
        // einstehen müsste. Verdeckte Felder bleiben dagegen stehen: Dass jemand ein
        // Kennwort gewechselt hat, ist genau die Auskunft, die das Protokoll geben soll.
        if ([] === $changes) {
            return;
        }

        $this->pending[] = [
            'entity' => $entity,
            'action' => $action,
            'changes' => $changes,
            'auditable' => $auditable,
        ];
    }

    /**
     * @param array<string, array{old: string|null, new: string|null}> $changes
     */
    private function describe(object $entity, AuditAction $action, array $changes, Auditable $auditable): AuditLog
    {
        $actor = $this->security->getUser();

        return new AuditLog(
            $this->clock->now(),
            $actor instanceof User ? $actor->getId() : null,
            $this->labelOf($actor),
            $auditable->subjectType,
            $this->identify($entity),
            $action,
            $this->conceal($auditable, $changes),
        );
    }

    /**
     * Wer gehandelt hat.
     *
     * Über die Schnittstelle handelt das Token und nicht die Person, die es ausgegeben
     * hat. Deshalb steht dort sein Name und keine Kontokennung: Ein Eintrag, der das
     * ausgebende Konto nennt, behauptete, jemand hätte am Bildschirm gesessen.
     */
    private function labelOf(?object $actor): ?string
    {
        if ($actor instanceof ApiToken) {
            return \sprintf('%s (%s)', $actor->getName(), $actor->getPrefix());
        }

        return $actor instanceof User ? $actor->getUserIdentifier() : null;
    }

    /**
     * @param array<string, mixed> $changeSet
     *
     * @return array<string, array{old: string|null, new: string|null}>
     */
    private function changesOf(array $changeSet): array
    {
        $changes = [];

        foreach ($changeSet as $field => $values) {
            // Doctrine legt für eine geänderte Sammlung keinen alten und neuen Einzelwert
            // ab. Was sich in einer Sammlung getan hat, steht an ihren Elementen — und die
            // laufen als eigene Änderungen durch diesen Listener.
            if (!\is_array($values)) {
                continue;
            }

            $changes[$field] = [
                'old' => self::describeValue($values[0] ?? null),
                'new' => self::describeValue($values[1] ?? null),
            ];
        }

        return $changes;
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array<string, array{old: string|null, new: string|null}>
     */
    private function valuesOf(ClassMetadata $metadata, object $entity, bool $isNew): array
    {
        $changes = [];

        foreach ($metadata->getFieldNames() as $field) {
            $value = self::describeValue($metadata->getFieldValue($entity, $field));

            $changes[$field] = $isNew
                ? ['old' => null, 'new' => $value]
                : ['old' => $value, 'new' => null];
        }

        return $changes;
    }

    /**
     * @param array<string, array{old: string|null, new: string|null}> $changes
     *
     * @return array<string, array{old: string|null, new: string|null}>
     */
    private function conceal(Auditable $auditable, array $changes): array
    {
        foreach ($auditable->hidden as $field) {
            if (!isset($changes[$field])) {
                continue;
            }

            $changes[$field] = ['old' => self::HIDDEN, 'new' => self::HIDDEN];
        }

        return $changes;
    }

    private function identify(object $entity): string
    {
        if (method_exists($entity, 'getId')) {
            $id = $entity->getId();

            if (null !== $id) {
                return (string) $id;
            }
        }

        return '';
    }

    /**
     * @param class-string $class
     */
    private function auditable(string $class): Auditable|false
    {
        return $this->known[$class] ??= $this->readAttribute($class);
    }

    /**
     * @param class-string $class
     */
    private function readAttribute(string $class): Auditable|false
    {
        $attributes = (new \ReflectionClass($class))->getAttributes(Auditable::class);

        return [] === $attributes ? false : $attributes[0]->newInstance();
    }

    private static function describeValue(mixed $value): ?string
    {
        return match (true) {
            null === $value => null,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format(\DATE_ATOM),
            \is_bool($value) => $value ? 'true' : 'false',
            \is_scalar($value) => (string) $value,
            \is_array($value) => json_encode($value, \JSON_THROW_ON_ERROR),
            $value instanceof \Stringable => (string) $value,
            default => $value::class,
        };
    }
}
