<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\RoomColor;
use App\Enum\RoomIcon;
use App\Repository\RoomRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Raum, der Ort, an dem gemessen und geheizt wird.
 *
 * Ein Raum mit Daten verschwindet nicht. Sobald Messwerte, Heizintervalle oder
 * Ablesungen an ihm hängen, ist Löschen ausgeschlossen; er wird deaktiviert. Er ist damit
 * in der Gegenwart unsichtbar und in jeder Auswertung der Vergangenheit vollständig da.
 * Ein gelöschter Raum machte jede Auswertung, die ihn enthält, unlesbar.
 *
 * Das Objekt steht neben der Einheit auch dann dabei, wenn es sich aus ihr ergibt: Jede
 * Abfrage schränkt auf das gewählte Objekt ein, und das soll ohne Umweg über zwei weitere
 * Tabellen gehen.
 */
#[ORM\Entity(repositoryClass: RoomRepository::class)]
#[ORM\Table(name: 'app_room')]
#[ORM\Index(name: 'idx_app_room_order', columns: ['unit_id', 'position'])]
#[Auditable(subjectType: 'room')]
class Room
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Property $property;

    #[ORM\ManyToOne(targetEntity: Unit::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Unit $unit;

    #[ORM\Column(length: 120)]
    private string $name;

    /**
     * Die Stelle in der selbst gewählten Reihenfolge. Sie ist kein Rang und keine Kennung —
     * sie hält nur fest, wie jemand seine Räume sortiert haben will.
     */
    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column(length: 20, enumType: RoomColor::class)]
    private RoomColor $color = RoomColor::Slate;

    #[ORM\Column(length: 30, enumType: RoomIcon::class)]
    private RoomIcon $icon = RoomIcon::Other;

    /**
     * Die Wohnfläche in Quadratmetern — die Bezugsgröße, nach der sich Grundkosten
     * verteilen.
     *
     * @var ?numeric-string
     */
    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    private ?string $area = null;

    #[ORM\Column]
    private bool $active = true;

    public function __construct(Unit $unit, string $name, int $position = 0)
    {
        $this->unit = $unit;
        $this->property = $unit->getProperty();
        $this->name = $name;
        $this->position = $position;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getUnit(): Unit
    {
        return $this->unit;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function getColor(): RoomColor
    {
        return $this->color;
    }

    public function setColor(RoomColor $color): void
    {
        $this->color = $color;
    }

    public function getIcon(): RoomIcon
    {
        return $this->icon;
    }

    public function setIcon(RoomIcon $icon): void
    {
        $this->icon = $icon;
    }

    /**
     * @return ?numeric-string
     */
    public function getArea(): ?string
    {
        return $this->area;
    }

    /**
     * @param ?numeric-string $area
     */
    public function setArea(?string $area): void
    {
        $this->area = $area;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }
}
