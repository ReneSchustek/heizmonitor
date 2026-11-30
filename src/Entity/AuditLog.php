<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AuditAction;
use App\Repository\AuditLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Eintrag im Änderungsprotokoll.
 *
 * Ohne Fremdschlüssel auf das Konto. Ein Protokoll, das an den Zeilen hängt, über die
 * es berichtet, verliert seine Aussage genau dann, wenn sie am meisten gebraucht wird: Wer
 * ein Konto löscht, löschte sonst die Spur, die von ihm übrig ist. Festgehalten werden
 * Kennung und Bezeichnung als Text, wie sie zum Zeitpunkt der Änderung galten.
 *
 * Der Eintrag hat keine Setzer. Er entsteht einmal und bleibt, wie er ist.
 */
#[ORM\Entity(repositoryClass: AuditLogRepository::class)]
#[ORM\Table(name: 'app_audit_log')]
#[ORM\Index(name: 'idx_app_audit_log_occurred', columns: ['occurred_at'])]
#[ORM\Index(name: 'idx_app_audit_log_subject', columns: ['subject_type', 'subject_id'])]
#[ORM\Index(name: 'idx_app_audit_log_actor', columns: ['actor_label'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $occurredAt;

    /** Die Kennung des Kontos, das die Änderung ausgelöst hat — oder nichts. */
    #[ORM\Column(nullable: true)]
    private ?int $actorId = null;

    /**
     * Die Adresse des Kontos, wie sie damals lautete. `null` steht für eine Änderung ohne
     * angemeldetes Konto — Konsole, Warteschlange, Zeitplan.
     */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $actorLabel = null;

    #[ORM\Column(length: 60)]
    private string $subjectType;

    #[ORM\Column(length: 120)]
    private string $subjectId;

    #[ORM\Column(length: 20, enumType: AuditAction::class)]
    private AuditAction $action;

    /**
     * Je geändertem Feld der alte und der neue Wert. Bei verdeckten Feldern steht dort,
     * dass sich etwas geändert hat, aber nicht was.
     *
     * @var array<string, array{old: string|null, new: string|null}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $changes;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reason = null;

    /**
     * @param array<string, array{old: string|null, new: string|null}> $changes
     */
    public function __construct(
        \DateTimeImmutable $occurredAt,
        ?int $actorId,
        ?string $actorLabel,
        string $subjectType,
        string $subjectId,
        AuditAction $action,
        array $changes,
        ?string $reason = null,
    ) {
        $this->occurredAt = $occurredAt;
        $this->actorId = $actorId;
        $this->actorLabel = $actorLabel;
        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;
        $this->action = $action;
        $this->changes = $changes;
        $this->reason = $reason;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    public function getActorLabel(): ?string
    {
        return $this->actorLabel;
    }

    public function getSubjectType(): string
    {
        return $this->subjectType;
    }

    public function getSubjectId(): string
    {
        return $this->subjectId;
    }

    public function getAction(): AuditAction
    {
        return $this->action;
    }

    /**
     * @return array<string, array{old: string|null, new: string|null}>
     */
    public function getChanges(): array
    {
        return $this->changes;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }
}
