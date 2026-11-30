<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Repository\HeatingScheduleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Zeitplan: wiederkehrende Sollwerte nach Wochentag und Uhrzeit.
 *
 * Er steht neben dem Wochenprogramm der Anlage, nicht darüber. Die Anwendung setzt zum
 * vorgesehenen Zeitpunkt einen Sollwert wie ein Mensch am Rad; sie schreibt kein Programm
 * in die Anlage. Ein dort hineingeschriebener Plan wäre von außen nicht mehr
 * nachvollziehbar und ließe sich nicht sauber zurücknehmen.
 *
 * Der speziellste Plan gewinnt: Gerät vor Raum vor Gruppe vor Objekt. Ohne diese Regel
 * wäre bei zwei zutreffenden Plänen nicht zu sagen, welcher gilt — und das Ergebnis hinge
 * an der Reihenfolge in der Datenbank.
 *
 * Ein angehaltener Plan bleibt vollständig erhalten. Anhalten ist kein Löschen; wer
 * einen Plan für den Sommer aussetzt, will ihn im Herbst wiederhaben.
 */
#[ORM\Entity(repositoryClass: HeatingScheduleRepository::class)]
#[ORM\Table(name: 'app_heating_schedule')]
#[Auditable(subjectType: 'heating_schedule')]
class HeatingSchedule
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

    /** Genau eine der drei Zuordnungen ist gesetzt — oder keine: dann gilt er für das Objekt. */
    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?SmartHomeDevice $device = null;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Room $room = null;

    #[ORM\ManyToOne(targetEntity: DeviceGroup::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?DeviceGroup $group = null;

    /** Ob der Plan läuft. Ein angehaltener bleibt vollständig erhalten. */
    #[ORM\Column]
    private bool $active = true;

    /**
     * Der Umschaltpunkt, der zuletzt ausgeführt wurde. Er sagt dem Lauf, was seit dem
     * letzten Mal fällig geworden ist — ohne ihn würde nach einem Neustart entweder alles
     * oder nichts nachgeholt.
     */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastAppliedAt = null;

    /** Der zuletzt vom Plan gesetzte Wert — die Grundlage der Kollisionserkennung. */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $lastAppliedCelsius = null;

    /**
     * Wann zuletzt auffiel, dass jemand anderes gegen diesen Plan geschaltet hat — in aller
     * Regel ein Wochenprogramm in der Anlage selbst.
     */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $collisionNoticedAt = null;

    /** @var Collection<int, ScheduleEntry> */
    #[ORM\OneToMany(targetEntity: ScheduleEntry::class, mappedBy: 'schedule', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['time' => \SortDirection::Ascending])]
    private Collection $entries;

    public function __construct(Property $property, string $name)
    {
        $this->property = $property;
        $this->name = $name;
        $this->entries = new ArrayCollection();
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

    public function getDevice(): ?SmartHomeDevice
    {
        return $this->device;
    }

    public function setDevice(?SmartHomeDevice $device): void
    {
        $this->device = $device;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function setRoom(?Room $room): void
    {
        $this->room = $room;
    }

    public function getGroup(): ?DeviceGroup
    {
        return $this->group;
    }

    public function setGroup(?DeviceGroup $group): void
    {
        $this->group = $group;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getLastAppliedAt(): ?\DateTimeImmutable
    {
        return $this->lastAppliedAt;
    }

    public function getLastAppliedCelsius(): ?float
    {
        return null === $this->lastAppliedCelsius ? null : (float) $this->lastAppliedCelsius;
    }

    public function getCollisionNoticedAt(): ?\DateTimeImmutable
    {
        return $this->collisionNoticedAt;
    }

    public function noticedCollision(\DateTimeImmutable $moment): void
    {
        $this->collisionNoticedAt = $moment;
    }

    /**
     * Hält fest, bis wohin der Plan abgearbeitet ist.
     */
    public function applied(\DateTimeImmutable $moment, ?float $celsius = null): void
    {
        $this->lastAppliedAt = $moment;

        if (null !== $celsius) {
            $this->lastAppliedCelsius = \sprintf('%.2F', $celsius);
        }
    }

    /**
     * @return Collection<int, ScheduleEntry>
     */
    public function getEntries(): Collection
    {
        return $this->entries;
    }

    public function addEntry(ScheduleEntry $entry): void
    {
        if (!$this->entries->contains($entry)) {
            $this->entries->add($entry);
        }

        $entry->belongsTo($this);
    }

    public function removeEntry(ScheduleEntry $entry): void
    {
        $this->entries->removeElement($entry);
    }

    /**
     * Wie genau dieser Plan zutrifft: je größer, desto spezieller.
     *
     * Gerät vor Raum vor Gruppe vor Objekt — die Regel steht hier und nicht über drei
     * Abfragen verteilt.
     */
    public function specificity(): int
    {
        return match (true) {
            null !== $this->device => 4,
            null !== $this->room => 3,
            null !== $this->group => 2,
            default => 1,
        };
    }

    public function scope(): string
    {
        return match ($this->specificity()) {
            4 => 'schedule.scope.device',
            3 => 'schedule.scope.room',
            2 => 'schedule.scope.group',
            default => 'schedule.scope.property',
        };
    }
}
