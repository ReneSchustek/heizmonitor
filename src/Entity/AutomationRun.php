<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AutomationOutcome;
use App\Repository\AutomationRunRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Lauf einer Automation.
 *
 * Ohne Protokoll wäre eine Automation eine Anlage, die von selbst schaltet und niemandem
 * Rechenschaft schuldet. Die Bestätigung entfällt hier — deshalb muss hinterher
 * nachlesbar sein, was aus welchem Grund geschah.
 *
 * Nur Läufe, die etwas aussagen, entstehen. Ein Eintrag je Minute und Automation ergäbe
 * ein Protokoll, in dem nichts steht; geschrieben wird, wenn der Auslöser zutraf — dann
 * aber auch dann, wenn nichts geschah.
 *
 * Die Befehlsgruppe steht dabei. Über sie führt der Weg in die Steuerungshistorie, wo
 * jeder einzelne Befehl mit seinem Ergebnis steht.
 */
#[ORM\Entity(repositoryClass: AutomationRunRepository::class)]
#[ORM\Table(name: 'app_automation_run')]
#[ORM\Index(name: 'idx_automation_run_day', columns: ['automation_id', 'ran_at'])]
class AutomationRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Automation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Automation $automation;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $ranAt;

    #[ORM\Column(length: 30, enumType: AutomationOutcome::class)]
    private AutomationOutcome $outcome;

    /** Der Übersetzungsschlüssel dessen, was der Auslöser beobachtet hat. */
    #[ORM\Column(length: 80)]
    private string $observationKey;

    /**
     * Die Zahlen des Beobachtungstexts.
     *
     * @var array<string, string|float>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $observation = [];

    /** Die Bedingung, an der es lag — als Schlüssel. Leer heißt: keine stand im Weg. */
    #[ORM\Column(length: 80, nullable: true)]
    private ?string $blockedBy = null;

    /** Die Steueraktion, die daraus wurde. Leer bei Läufen ohne Eingriff. */
    #[ORM\ManyToOne(targetEntity: ControlCommandGroup::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ControlCommandGroup $group = null;

    /** Wie viele Aktionen ausgeführt wurden. */
    #[ORM\Column]
    private int $actions = 0;

    /**
     * @param array<string, string|float> $observation
     */
    public function __construct(
        Automation $automation,
        \DateTimeImmutable $ranAt,
        AutomationOutcome $outcome,
        string $observationKey,
        array $observation = [],
    ) {
        $this->automation = $automation;
        $this->ranAt = $ranAt;
        $this->outcome = $outcome;
        $this->observationKey = $observationKey;
        $this->observation = $observation;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAutomation(): Automation
    {
        return $this->automation;
    }

    public function getRanAt(): \DateTimeImmutable
    {
        return $this->ranAt;
    }

    public function getOutcome(): AutomationOutcome
    {
        return $this->outcome;
    }

    public function getObservationKey(): string
    {
        return $this->observationKey;
    }

    /**
     * @return array<string, string|float>
     */
    public function getObservation(): array
    {
        return $this->observation;
    }

    public function getBlockedBy(): ?string
    {
        return $this->blockedBy;
    }

    public function setBlockedBy(?string $reason): void
    {
        $this->blockedBy = $reason;
    }

    public function getGroup(): ?ControlCommandGroup
    {
        return $this->group;
    }

    public function setGroup(?ControlCommandGroup $group): void
    {
        $this->group = $group;
    }

    public function getActions(): int
    {
        return $this->actions;
    }

    public function setActions(int $actions): void
    {
        $this->actions = max(0, $actions);
    }
}
