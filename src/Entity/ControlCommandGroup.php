<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\ControlGroupState;
use App\Enum\ControlOperation;
use App\Repository\ControlCommandGroupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Steueraktion — das, was jemand vorhatte.
 *
 * Sie steht über den einzelnen Befehlen, auch wenn es nur einer ist. „Alle Räume auf 18
 * Grad" ist eine Entscheidung und fünf Befehle; ohne die Klammer wären es fünf
 * unzusammenhängende Einträge, und die Rücknahme hätte nichts, worauf sie sich bezieht.
 *
 * Der Anlass gehört dazu. Er beantwortet später die Frage, warum die Heizung um drei
 * Uhr nachts auf 12 Grad ging.
 */
#[ORM\Entity(repositoryClass: ControlCommandGroupRepository::class)]
#[ORM\Table(name: 'app_control_group')]
#[ORM\Index(name: 'idx_app_control_group_created', columns: ['created_at'])]
#[Auditable(subjectType: 'control_group')]
class ControlCommandGroup
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Property $property;

    #[ORM\Column(length: 30, enumType: ControlOperation::class)]
    private ControlOperation $operation;

    /**
     * Wer sie ausgelöst hat. Leer heißt: die Anwendung selbst — ein Zeitplan, eine Regel.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $actor = null;

    /** Warum. Steht im Protokoll und erklärt den Eintrag ohne Nachfrage. */
    #[ORM\Column(length: 255)]
    private string $reason;

    #[ORM\Column(length: 20, enumType: ControlGroupState::class)]
    private ControlGroupState $state = ControlGroupState::Planned;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /**
     * Die Aktion, die diese hier zurücknimmt. Leer heißt: eine gewöhnliche Aktion.
     *
     * Eine Rücknahme überschreibt nichts. Sie ist eine eigene Aktion mit eigenen
     * Befehlen und verweist auf die ursprüngliche; die bleibt unverändert stehen. Anders
     * ließe sich später nicht mehr sagen, was damals wirklich geschah.
     */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?self $restores = null;

    /** @var Collection<int, ControlCommand> */
    #[ORM\OneToMany(targetEntity: ControlCommand::class, mappedBy: 'group')]
    private Collection $commands;

    public function __construct(
        Property $property,
        ControlOperation $operation,
        string $reason,
        \DateTimeImmutable $createdAt,
        ?User $actor = null,
    ) {
        $this->property = $property;
        $this->operation = $operation;
        $this->reason = $reason;
        $this->createdAt = $createdAt;
        $this->actor = $actor;
        $this->commands = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getOperation(): ControlOperation
    {
        return $this->operation;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getState(): ControlGroupState
    {
        return $this->state;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    /**
     * @return Collection<int, ControlCommand>
     */
    public function getCommands(): Collection
    {
        return $this->commands;
    }

    /**
     * Nimmt einen Befehl in die Aktion auf.
     *
     * Trägt den Befehl auch auf dieser Seite der Beziehung ein: Sonst kennte die Aktion
     * ihre Befehle innerhalb desselben Ablaufs nicht, und eine Auswertung unmittelbar nach
     * dem Anlegen fände nichts.
     */
    public function addCommand(ControlCommand $command): void
    {
        if (!$this->commands->contains($command)) {
            $this->commands->add($command);
        }
    }

    public function getRestores(): ?self
    {
        return $this->restores;
    }

    /**
     * Ob diese Aktion selbst eine Rücknahme ist.
     *
     * Eine Rücknahme lässt sich nicht zurücknehmen: Wer den Ausgangszustand wiederhaben
     * will, führt die ursprüngliche Aktion erneut aus. Alles andere endete in einer Kette,
     * bei der niemand mehr weiß, wo sie anfing.
     */
    public function isRollback(): bool
    {
        return null !== $this->restores;
    }

    public function restoresGroup(self $group): void
    {
        $this->restores = $group;
    }

    public function start(): void
    {
        $this->state = ControlGroupState::Running;
    }

    /**
     * Schließt die Gruppe mit dem Zustand, der zum Ergebnis gehört.
     */
    public function finish(int $successful, int $failed, \DateTimeImmutable $moment): void
    {
        $this->state = ControlGroupState::of($successful, $failed);
        $this->finishedAt = $moment;
    }

    public function rolledBack(\DateTimeImmutable $moment): void
    {
        $this->state = ControlGroupState::RolledBack;
        $this->finishedAt = $moment;
    }
}
