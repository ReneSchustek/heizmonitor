<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Repository\UnitRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Einheit — die Wohnung, auf die sich eine Abrechnung bezieht.
 *
 * Zwischen Objekt und Raum braucht es diese Ebene: Eine Heizkostenabrechnung bezieht sich
 * auf eine Wohnung, nicht auf ein Haus und nicht auf einen Raum. Ohne sie hinge jede
 * Abrechnung entweder am Objekt oder am Raum, beides falsch, sobald ein Objekt zwei
 * Wohnungen hat.
 *
 * Sie hängt am Objekt und wahlweise an einem Gebäude. Das Objekt steht auch dann dabei,
 * wenn ein Gebäude gesetzt ist: Jede Abfrage schränkt auf das gewählte Objekt ein, und das
 * soll ohne Umweg über das Gebäude gehen.
 */
#[ORM\Entity(repositoryClass: UnitRepository::class)]
#[ORM\Table(name: 'app_unit')]
#[Auditable(subjectType: 'unit')]
class Unit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Property $property;

    #[ORM\ManyToOne(targetEntity: Building::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Building $building = null;

    #[ORM\Column(length: 120)]
    private string $name;

    /** Wo sie liegt — „Erdgeschoss links", „2. Obergeschoss". Frei benannt. */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $location = null;

    /** Quadratmeter. Bezugsgröße mancher Abrechnung, deshalb genau und nicht gerundet. */
    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    private ?string $area = null;

    #[ORM\Column]
    private bool $active = true;

    public function __construct(Property $property, string $name, ?Building $building = null)
    {
        $this->property = $property;
        $this->name = $name;
        $this->building = $building;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getBuilding(): ?Building
    {
        return $this->building;
    }

    public function setBuilding(?Building $building): void
    {
        $this->building = $building;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): void
    {
        $this->location = $location;
    }

    public function getArea(): ?string
    {
        return $this->area;
    }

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
