<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\ControlCommandState;
use App\Enum\ControlOperation;
use App\Repository\ControlCommandRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Steuerbefehl an genau ein Gerät.
 *
 * Der Vorzustand steht dabei. Ohne ihn gibt es keine Rücknahme — und ohne Rücknahme ist
 * eine falsch gesetzte Temperatur ein Fall für die Wohnung, nicht für die Anwendung.
 *
 * Ein Befehl ohne gesicherten Vorzustand ist gekennzeichnet. Ließ sich der Zustand vor
 * der Ausführung nicht lesen, wird trotzdem gesetzt, sofern der Wert nicht vom Vorzustand
 * abhängt; die Rücknahme lässt ihn aus. Auf einen geratenen Vorzustand zurückzustellen
 * wäre schlimmer als gar nicht.
 *
 * Erfolg heißt: nachgelesen und bestätigt. Eine Anlage, die einen Befehl annimmt und
 * nicht ausführt, endet hier auf `Failed`.
 */
#[ORM\Entity(repositoryClass: ControlCommandRepository::class)]
#[ORM\Table(name: 'app_control_command')]
#[ORM\Index(name: 'idx_app_control_command_state', columns: ['state'])]
#[Auditable(subjectType: 'control_command')]
class ControlCommand
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ControlCommandGroup::class, inversedBy: 'commands')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ControlCommandGroup $group;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SmartHomeDevice $device;

    #[ORM\Column(length: 30, enumType: ControlOperation::class)]
    private ControlOperation $operation;

    /**
     * Was gesetzt werden soll, in seiner fachlichen Form — eine Temperatur, eine
     * Betriebsart, ein Zeitraum. Als JSON, weil die Aktionen verschiedene Formen haben und
     * eine Spalte je Aktion die Tabelle mit leeren Feldern füllte.
     *
     * @var array<string, scalar>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $parameters;

    /**
     * Der Zustand unmittelbar vor der Ausführung. Leer heißt: nicht lesbar gewesen.
     *
     * @var array<string, scalar>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $previousState = null;

    #[ORM\Column(length: 20, enumType: ControlCommandState::class)]
    private ControlCommandState $state = ControlCommandState::Pending;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $problem = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /**
     * @param array<string, scalar> $parameters
     */
    public function __construct(
        ControlCommandGroup $group,
        SmartHomeDevice $device,
        ControlOperation $operation,
        array $parameters,
        \DateTimeImmutable $createdAt,
    ) {
        $this->group = $group;
        $this->device = $device;
        $this->operation = $operation;
        $this->parameters = $parameters;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGroup(): ControlCommandGroup
    {
        return $this->group;
    }

    public function getDevice(): SmartHomeDevice
    {
        return $this->device;
    }

    public function getOperation(): ControlOperation
    {
        return $this->operation;
    }

    /**
     * @return array<string, scalar>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * @return array<string, scalar>|null
     */
    public function getPreviousState(): ?array
    {
        return $this->previousState;
    }

    public function getState(): ControlCommandState
    {
        return $this->state;
    }

    public function getProblem(): ?string
    {
        return $this->problem;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    /**
     * Ob der Befehl noch auf Ausführung wartet. Nur dann darf er ausgeführt werden — das
     * ist die Sicherung gegen eine zweimal zugestellte Nachricht.
     */
    public function isFinished(): bool
    {
        return ControlCommandState::Pending !== $this->state && ControlCommandState::Running !== $this->state;
    }

    public function isPending(): bool
    {
        return ControlCommandState::Pending === $this->state;
    }

    /**
     * Ob sich der Befehl zurücknehmen lässt: nur mit gesichertem Vorzustand und nur, wenn
     * er auch etwas verändert hat.
     */
    public function isReversible(): bool
    {
        return ControlCommandState::Success === $this->state && null !== $this->previousState;
    }

    /**
     * @param array<string, scalar>|null $previousState
     */
    public function begin(\DateTimeImmutable $moment, ?array $previousState): void
    {
        $this->state = ControlCommandState::Running;
        $this->startedAt = $moment;
        $this->previousState = $previousState;
    }

    public function succeeded(\DateTimeImmutable $moment): void
    {
        $this->state = ControlCommandState::Success;
        $this->finishedAt = $moment;
        $this->problem = null;
    }

    public function failed(string $problem, \DateTimeImmutable $moment): void
    {
        $this->state = ControlCommandState::Failed;
        $this->finishedAt = $moment;
        $this->problem = $problem;
    }

    public function cancelled(string $problem, \DateTimeImmutable $moment): void
    {
        $this->state = ControlCommandState::Cancelled;
        $this->finishedAt = $moment;
        $this->problem = $problem;
    }
}
