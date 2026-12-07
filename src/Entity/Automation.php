<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\AutomationOutcome;
use App\Enum\AutomationTriggerKind;
use App\Repository\AutomationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Regel, die die Anwendung selbsttätig ausführt: Wenn das passiert, tue jenes.
 *
 * Hier greift die Anwendung ohne Rückfrage in eine bewohnte Wohnung ein. Dafür gelten
 * vier Sicherungen: Eine Automation ist abschaltbar, nachvollziehbar, protokolliert und
 * vorab erprobbar.
 *
 * Ausgeführt wird beim Eintreten des Auslösers und erst wieder, wenn er zwischendurch nicht mehr
 * zutraf. Sonst griffe eine Automation bei einem dauerhaft kalten Raum jede Minute ein und liefe
 * nach wenigen Minuten in ihre Höchstzahl.
 *
 * Die Höchstzahl je Tag schaltet ab, statt zu drosseln. Eine schwingende Bedingung
 * könnte sonst stundenlang hin- und herschalten; wer das erst am Verbrauch merkt, hat einen
 * Winter lang geheizt und gelüftet zugleich. Abschalten ist laut, Drosseln ist leise.
 *
 * Ein laufender Urlaub hat Vorrang. Wer verreist ist, hat eine Entscheidung getroffen;
 * eine Automation, die sie überschreibt, macht aus einer Absenkung eine Überraschung. Wer
 * es anders will, sagt es dieser Automation ausdrücklich.
 */
#[ORM\Entity(repositoryClass: AutomationRepository::class)]
#[ORM\Table(name: 'app_automation')]
#[Auditable(subjectType: 'automation', ignored: ['lastRunAt', 'lastOutcome', 'triggerHeld'])]
class Automation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(length: 30, enumType: AutomationTriggerKind::class)]
    private AutomationTriggerKind $trigger;

    /** Der Raum, auf den sich der Auslöser bezieht. */
    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Room $triggerRoom = null;

    /** Das Gerät, auf das sich der Auslöser bezieht. */
    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?SmartHomeDevice $triggerDevice = null;

    /** Grad, Minuten oder ein Versatz in Minuten — je nach Art des Auslösers. */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $triggerValue = null;

    /** Die Uhrzeit des Zeitauslösers, als Stunde und Minute. */
    #[ORM\Column(nullable: true)]
    private ?int $triggerHour = null;

    #[ORM\Column(nullable: true)]
    private ?int $triggerMinute = null;

    /**
     * Die Wochentage, an denen der Zeitauslöser gilt — 1 für Montag bis 7 für Sonntag.
     *
     * Leer heißt: an jedem Tag.
     *
     * @var list<int>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $weekdays = [];

    /**
     * @var Collection<int, AutomationCondition>
     */
    #[ORM\OneToMany(targetEntity: AutomationCondition::class, mappedBy: 'automation', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $conditions;

    /**
     * @var Collection<int, AutomationAction>
     */
    #[ORM\OneToMany(targetEntity: AutomationAction::class, mappedBy: 'automation', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $actions;

    #[ORM\Column]
    private bool $active = true;

    /**
     * Ob sie zu ihrem laufenden Auslöser schon ausgeführt hat. Fällt zurück, sobald der Auslöser
     * nicht mehr zutrifft oder jemand ihn ändert.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $triggerHeld = false;

    /** Wie oft sie je Tag höchstens ausführen darf. Vorgabe, einstellbar. */
    #[ORM\Column]
    private int $dailyLimit = 6;

    /** Ob sie auch dann eingreift, wenn ein Urlaub oder eine Auszeit läuft. */
    #[ORM\Column]
    private bool $overridesAbsence = false;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastRunAt = null;

    #[ORM\Column(length: 30, nullable: true, enumType: AutomationOutcome::class)]
    private ?AutomationOutcome $lastOutcome = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(Property $property, string $name, AutomationTriggerKind $trigger)
    {
        $this->property = $property;
        $this->name = $name;
        $this->trigger = $trigger;
        $this->triggerHeld = false;
        $this->conditions = new ArrayCollection();
        $this->actions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getTrigger(): AutomationTriggerKind
    {
        return $this->trigger;
    }

    public function setTrigger(AutomationTriggerKind $trigger): void
    {
        $this->trigger = $trigger;
        $this->triggerHeld = false;
    }

    public function getTriggerRoom(): ?Room
    {
        return $this->triggerRoom;
    }

    public function setTriggerRoom(?Room $room): void
    {
        $this->triggerRoom = $room;
        $this->triggerHeld = false;
    }

    public function getTriggerDevice(): ?SmartHomeDevice
    {
        return $this->triggerDevice;
    }

    public function setTriggerDevice(?SmartHomeDevice $device): void
    {
        $this->triggerDevice = $device;
        $this->triggerHeld = false;
    }

    public function getTriggerValue(): ?float
    {
        return $this->triggerValue;
    }

    public function setTriggerValue(?float $value): void
    {
        $this->triggerValue = $value;
        $this->triggerHeld = false;
    }

    public function getTriggerHour(): ?int
    {
        return $this->triggerHour;
    }

    public function setTriggerHour(?int $hour): void
    {
        $this->triggerHour = null === $hour ? null : min(23, max(0, $hour));
        $this->triggerHeld = false;
    }

    public function getTriggerMinute(): ?int
    {
        return $this->triggerMinute;
    }

    public function setTriggerMinute(?int $minute): void
    {
        $this->triggerMinute = null === $minute ? null : min(59, max(0, $minute));
        $this->triggerHeld = false;
    }

    /**
     * @return list<int>
     */
    public function getWeekdays(): array
    {
        return $this->weekdays;
    }

    /**
     * @param list<int> $weekdays
     */
    public function setWeekdays(array $weekdays): void
    {
        $days = array_values(array_unique(array_filter($weekdays, static fn (int $day): bool => $day >= 1 && $day <= 7)));
        sort($days);

        $this->weekdays = $days;
        $this->triggerHeld = false;
    }

    /**
     * Ob dieser Wochentag gemeint ist. Ohne Angabe gilt jeder.
     */
    public function coversWeekday(int $weekday): bool
    {
        return [] === $this->weekdays || \in_array($weekday, $this->weekdays, true);
    }

    /**
     * @return Collection<int, AutomationCondition>
     */
    public function getConditions(): Collection
    {
        return $this->conditions;
    }

    public function addCondition(AutomationCondition $condition): void
    {
        if (!$this->conditions->contains($condition)) {
            $condition->belongTo($this, $this->positionAfter($this->conditions));
            $this->conditions->add($condition);
        }
    }

    public function removeCondition(AutomationCondition $condition): void
    {
        $this->conditions->removeElement($condition);
    }

    /**
     * @return Collection<int, AutomationAction>
     */
    public function getActions(): Collection
    {
        return $this->actions;
    }

    public function addAction(AutomationAction $action): void
    {
        if (!$this->actions->contains($action)) {
            $action->belongTo($this, $this->positionAfter($this->actions));
            $this->actions->add($action);
        }
    }

    public function removeAction(AutomationAction $action): void
    {
        $this->actions->removeElement($action);
    }

    /**
     * Die Aktionen in ihrer festen Reihenfolge.
     *
     * Die Zuordnung ist bereits nach Position sortiert; eine zweite Sortierung hier wäre
     * eine zweite Stelle, an der jemand die Reihenfolge ändern könnte.
     *
     * @return list<AutomationAction>
     */
    public function orderedActions(): array
    {
        return array_values($this->actions->toArray());
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
        // Wer sie wieder einschaltet, erwartet, dass sie den laufenden Zustand neu bewertet.
        $this->triggerHeld = false;
    }

    public function getDailyLimit(): int
    {
        return $this->dailyLimit;
    }

    public function setDailyLimit(int $limit): void
    {
        $this->dailyLimit = max(1, $limit);
    }

    public function overridesAbsence(): bool
    {
        return $this->overridesAbsence;
    }

    public function setOverridesAbsence(bool $overrides): void
    {
        $this->overridesAbsence = $overrides;
    }

    public function getLastRunAt(): ?\DateTimeImmutable
    {
        return $this->lastRunAt;
    }

    public function getLastOutcome(): ?AutomationOutcome
    {
        return $this->lastOutcome;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    public function isTriggerHeld(): bool
    {
        return $this->triggerHeld;
    }

    /**
     * Sie hat ausgeführt; bis der Auslöser einmal nicht mehr zutrifft, geschieht nichts mehr.
     */
    public function holdTrigger(): void
    {
        $this->triggerHeld = true;
    }

    public function releaseTrigger(): void
    {
        $this->triggerHeld = false;
    }

    /**
     * Hinter dem letzten, nicht an die Stelle der Anzahl: Nach einem Entfernen trügen sonst
     * zwei Einträge dieselbe Nummer, und ihre Reihenfolge wäre dem Zufall überlassen.
     *
     * @param Collection<int, covariant AutomationCondition|AutomationAction> $entries
     */
    private function positionAfter(Collection $entries): int
    {
        $last = -1;

        foreach ($entries as $entry) {
            $last = max($last, $entry->getPosition());
        }

        return $last + 1;
    }

    /**
     * Hält fest, wie ein Lauf ausging.
     */
    public function ran(\DateTimeImmutable $moment, AutomationOutcome $outcome): void
    {
        $this->lastRunAt = $moment;
        $this->lastOutcome = $outcome;
    }

    /**
     * Schaltet sich ab, weil die Höchstzahl erreicht ist.
     *
     * Abschalten und nicht drosseln. Eine gedrosselte Automation schaltet morgen weiter
     * hin und her; eine abgeschaltete fällt auf.
     */
    public function stopAtLimit(\DateTimeImmutable $moment): void
    {
        $this->active = false;
        $this->ran($moment, AutomationOutcome::LimitReached);
    }
}
