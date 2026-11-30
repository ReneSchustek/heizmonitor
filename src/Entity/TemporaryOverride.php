<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\OverrideKind;
use App\Enum\OverrideState;
use App\Repository\TemporaryOverrideRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Abweichung mit Ablaufdatum: Urlaub oder Handgriff zwischendurch.
 *
 * Beide sind dasselbe Muster: Zustand merken, abweichenden Wert setzen, nach Ablauf
 * zurücksetzen. Zwei Ablagen dafür liefen über kurz oder lang auseinander.
 *
 * Die Fälligkeit steht in der Datenbank, nicht in einem Prozess. Ein Neustart der
 * Anwendung darf keine geplante Wiederherstellung verlieren — eine Absenkung, die niemand
 * mehr beendet, heizt die Wohnung wochenlang nicht.
 *
 * Die setzende und die wiederherstellende Aktion stehen dabei. Damit ist später zu
 * sagen, was gesetzt wurde und worauf zurückgestellt — beides steht als gewöhnliche
 * Steueraktion in der Historie.
 */
#[ORM\Entity(repositoryClass: TemporaryOverrideRepository::class)]
#[ORM\Table(name: 'app_temporary_override')]
#[ORM\Index(name: 'idx_override_due', columns: ['state', 'starts_at', 'ends_at'])]
#[Auditable(subjectType: 'temporary_override')]
class TemporaryOverride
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

    #[ORM\Column(length: 20, enumType: OverrideKind::class)]
    private OverrideKind $kind;

    #[ORM\Column(length: 20, enumType: OverrideState::class)]
    private OverrideState $state = OverrideState::Planned;

    /** Der Sollwert, der während der Auszeit gilt. Leer heißt: relativ. */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $celsius = null;

    /** Die Verstellung gegenüber dem jeweiligen aktuellen Wert. Leer heißt: fester Wert. */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $delta = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $endsAt;

    /**
     * Die Aktion, die die Auszeit gesetzt hat. Aus ihren Befehlen kommt der Vorzustand, auf
     * den am Ende zurückgestellt wird.
     */
    #[ORM\ManyToOne(targetEntity: ControlCommandGroup::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ControlCommandGroup $appliedBy = null;

    #[ORM\ManyToOne(targetEntity: ControlCommandGroup::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ControlCommandGroup $restoredBy = null;

    /**
     * Die Aktion, die den Urlaubszeitraum in der Anlage eingetragen hat, und die, die ihn
     * wieder austrägt. Ein Zeitraum ohne Jahr kehrt jedes Jahr wieder — er wird
     * ausgetragen, bis das gelungen ist.
     */
    #[ORM\ManyToOne(targetEntity: ControlCommandGroup::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ControlCommandGroup $vacationBy = null;

    #[ORM\ManyToOne(targetEntity: ControlCommandGroup::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ControlCommandGroup $vacationWithdrawnBy = null;

    /** Ob der Ausgang des Eintragens schon angesehen wurde — ein Hinweis kommt genau einmal. */
    #[ORM\Column(options: ['default' => false])]
    private bool $vacationReviewed = false;

    /**
     * Wann zuletzt nachgesehen wurde, ob an den Geräten noch der Wert der Auszeit steht.
     * Der eigene Zeitplan der Anlage setzt ihn sonst am nächsten Schaltpunkt zurück.
     */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $checkedAt = null;

    /**
     * Wie oft die Wiederherstellung schon versucht wurde, und wann der nächste Versuch
     * fällig ist. Beides steht hier und nicht in einer Warteschlange: Ein Neustart darf den
     * Versuch nicht verlieren.
     */
    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $nextAttemptAt = null;

    /**
     * Was bei dieser Auszeit nicht ehrlich möglich war — Geräte ohne gesicherten
     * Vorzustand, eine gescheiterte Wiederherstellung. Der Hinweis bleibt sichtbar, bis
     * jemand ihn zur Kenntnis nimmt.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notice = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $acknowledgedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $actor = null;

    /**
     * Die Auswahl, wie sie getroffen wurde. Aufgelöst wird sie erst beim Beginn: Was zu dem
     * Zeitpunkt im Zimmer hängt, ist gemeint — nicht, was beim Anlegen dort hing.
     *
     * @var Collection<int, Room>
     */
    #[ORM\ManyToMany(targetEntity: Room::class)]
    #[ORM\JoinTable(name: 'app_override_room')]
    private Collection $rooms;

    /** @var Collection<int, SmartHomeDevice> */
    #[ORM\ManyToMany(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinTable(name: 'app_override_device_choice')]
    private Collection $devices;

    /** @var Collection<int, DeviceGroup> */
    #[ORM\ManyToMany(targetEntity: DeviceGroup::class)]
    #[ORM\JoinTable(name: 'app_override_group')]
    private Collection $groups;

    /**
     * Die Zeitpläne, die für die Dauer ausgesetzt wurden — und nur die, die vorher liefen.
     * Wer einen Plan vor dem Urlaub selbst angehalten hat, findet ihn danach angehalten vor.
     *
     * @var Collection<int, HeatingSchedule>
     */
    #[ORM\ManyToMany(targetEntity: HeatingSchedule::class)]
    #[ORM\JoinTable(name: 'app_override_schedule')]
    private Collection $suspendedSchedules;

    /** @var Collection<int, OverrideDevice> */
    #[ORM\OneToMany(targetEntity: OverrideDevice::class, mappedBy: 'override', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $affected;

    public function __construct(Property $property, string $name, OverrideKind $kind, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt)
    {
        $this->property = $property;
        $this->name = $name;
        $this->kind = $kind;
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
        $this->rooms = new ArrayCollection();
        $this->devices = new ArrayCollection();
        $this->groups = new ArrayCollection();
        $this->suspendedSchedules = new ArrayCollection();
        $this->affected = new ArrayCollection();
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

    public function getKind(): OverrideKind
    {
        return $this->kind;
    }

    public function setKind(OverrideKind $kind): void
    {
        $this->kind = $kind;
    }

    public function getState(): OverrideState
    {
        return $this->state;
    }

    public function getCelsius(): ?float
    {
        return null === $this->celsius ? null : (float) $this->celsius;
    }

    public function setCelsius(?float $celsius): void
    {
        $this->celsius = null === $celsius ? null : \sprintf('%.2F', $celsius);
    }

    public function getDelta(): ?float
    {
        return null === $this->delta ? null : (float) $this->delta;
    }

    public function setDelta(?float $delta): void
    {
        $this->delta = null === $delta ? null : \sprintf('%.2F', $delta);
    }

    /**
     * Ob sich die Auszeit auf den jeweiligen aktuellen Wert bezieht statt auf einen festen.
     */
    public function isRelative(): bool
    {
        return null !== $this->delta;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(\DateTimeImmutable $startsAt): void
    {
        $this->startsAt = $startsAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function setEndsAt(\DateTimeImmutable $endsAt): void
    {
        $this->endsAt = $endsAt;
    }

    public function getAppliedBy(): ?ControlCommandGroup
    {
        return $this->appliedBy;
    }

    public function getRestoredBy(): ?ControlCommandGroup
    {
        return $this->restoredBy;
    }

    public function getVacationBy(): ?ControlCommandGroup
    {
        return $this->vacationBy;
    }

    public function getVacationWithdrawnBy(): ?ControlCommandGroup
    {
        return $this->vacationWithdrawnBy;
    }

    public function isVacationReviewed(): bool
    {
        return $this->vacationReviewed;
    }

    public function getCheckedAt(): ?\DateTimeImmutable
    {
        return $this->checkedAt;
    }

    public function vacationEntered(ControlCommandGroup $group): void
    {
        $this->vacationBy = $group;
        $this->vacationReviewed = false;
    }

    public function vacationReviewed(): void
    {
        $this->vacationReviewed = true;
    }

    public function vacationWithdrawalOrdered(ControlCommandGroup $group): void
    {
        $this->vacationWithdrawnBy = $group;
    }

    public function checked(\DateTimeImmutable $moment): void
    {
        $this->checkedAt = $moment;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getNextAttemptAt(): ?\DateTimeImmutable
    {
        return $this->nextAttemptAt;
    }

    public function getNotice(): ?string
    {
        return $this->notice;
    }

    public function getAcknowledgedAt(): ?\DateTimeImmutable
    {
        return $this->acknowledgedAt;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function setActor(?User $actor): void
    {
        $this->actor = $actor;
    }

    /**
     * Ob ein Hinweis offen ist, den noch niemand zur Kenntnis genommen hat.
     */
    public function hasOpenNotice(): bool
    {
        return null !== $this->notice && null === $this->acknowledgedAt;
    }

    /**
     * Hält fest, was nicht ehrlich möglich war. Ein zweiter Hinweis überschreibt den ersten
     * nicht stillschweigend — er tritt an seine Stelle und setzt die Kenntnisnahme zurück.
     */
    public function note(string $notice): void
    {
        $this->notice = $notice;
        $this->acknowledgedAt = null;
    }

    public function acknowledge(\DateTimeImmutable $moment): void
    {
        $this->acknowledgedAt = $moment;
    }

    /**
     * Die Auszeit hat begonnen: Ab hier steht an den Geräten ein abweichender Wert.
     */
    public function started(ControlCommandGroup $group): void
    {
        $this->appliedBy = $group;
        $this->state = OverrideState::Active;
    }

    /**
     * Die Wiederherstellung ist beauftragt. Wann nachgesehen wird, steht in der Datenbank,
     * damit ein Neustart den Versuch nicht verliert.
     */
    public function restoreOrdered(?ControlCommandGroup $group, \DateTimeImmutable $checkAt): void
    {
        $this->restoredBy = $group;
        $this->state = OverrideState::Restoring;
        $this->nextAttemptAt = $checkAt;
        ++$this->attempts;
    }

    /**
     * Der Vorzustand steht wieder — oder es gab nichts wiederherzustellen.
     */
    public function restored(): void
    {
        $this->state = OverrideState::Completed;
        $this->nextAttemptAt = null;
    }

    public function failed(): void
    {
        $this->state = OverrideState::Failed;
        $this->nextAttemptAt = null;
    }

    /**
     * Vorzeitig beendet, bevor überhaupt etwas gesetzt war.
     */
    public function cancelled(): void
    {
        $this->state = OverrideState::Cancelled;
        $this->nextAttemptAt = null;
    }

    /**
     * @return Collection<int, Room>
     */
    public function getRooms(): Collection
    {
        return $this->rooms;
    }

    public function addRoom(Room $room): void
    {
        if (!$this->rooms->contains($room)) {
            $this->rooms->add($room);
        }
    }

    public function removeRoom(Room $room): void
    {
        $this->rooms->removeElement($room);
    }

    /**
     * @return Collection<int, SmartHomeDevice>
     */
    public function getDevices(): Collection
    {
        return $this->devices;
    }

    public function addDevice(SmartHomeDevice $device): void
    {
        if (!$this->devices->contains($device)) {
            $this->devices->add($device);
        }
    }

    public function removeDevice(SmartHomeDevice $device): void
    {
        $this->devices->removeElement($device);
    }

    /**
     * @return Collection<int, DeviceGroup>
     */
    public function getGroups(): Collection
    {
        return $this->groups;
    }

    public function addGroup(DeviceGroup $group): void
    {
        if (!$this->groups->contains($group)) {
            $this->groups->add($group);
        }
    }

    public function removeGroup(DeviceGroup $group): void
    {
        $this->groups->removeElement($group);
    }

    /**
     * @return Collection<int, HeatingSchedule>
     */
    public function getSuspendedSchedules(): Collection
    {
        return $this->suspendedSchedules;
    }

    public function suspended(HeatingSchedule $schedule): void
    {
        if (!$this->suspendedSchedules->contains($schedule)) {
            $this->suspendedSchedules->add($schedule);
        }
    }

    public function releaseSchedules(): void
    {
        $this->suspendedSchedules->clear();
    }

    /**
     * @return Collection<int, OverrideDevice>
     */
    public function getAffected(): Collection
    {
        return $this->affected;
    }

    public function affects(OverrideDevice $device): void
    {
        if (!$this->affected->contains($device)) {
            $this->affected->add($device);
        }

        $device->belongsTo($this);
    }
}
