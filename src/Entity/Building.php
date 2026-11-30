<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Repository\BuildingRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Gebäude innerhalb eines Objekts.
 *
 * Diese Ebene ist überspringbar. Eine einzelne Wohnung erzwingt kein Gebäude: Eine
 * Einheit darf unmittelbar am Objekt hängen. Wer sie erzwänge, verlangte vom häufigsten
 * Fall eine Angabe, die es dort gar nicht gibt.
 */
#[ORM\Entity(repositoryClass: BuildingRepository::class)]
#[ORM\Table(name: 'app_building')]
#[Auditable(subjectType: 'building')]
class Building
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Property $property;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column]
    private bool $active = true;

    public function __construct(Property $property, string $name)
    {
        $this->property = $property;
        $this->name = $name;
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

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }
}
