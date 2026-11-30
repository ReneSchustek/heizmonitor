<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\CostKind;
use App\Repository\CostCategoryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Kostenart — Nahwärme, Wasser, Wartung, was der Haushalt eben hat.
 *
 * Nichts davon steht im Programm. Nahwärme, Heizung und Wasser sind Vorschläge, die
 * jemand anlegt; jede Abrechnung führt andere Positionen, und eine fest verdrahtete Liste
 * wäre am Tag der ersten fremden Rechnung falsch.
 *
 * Der Verteilerschlüssel steht als Angabe da und wird nicht gerechnet. Was auf der
 * Rechnung steht — „70/30 nach Verbrauch" —, gehört zur Auskunft; daraus selbst zu rechnen
 * hieße, die Abrechnung nachzubauen. Geprüft wird sie später, gerechnet wird sie nicht.
 */
#[ORM\Entity(repositoryClass: CostCategoryRepository::class)]
#[ORM\Table(name: 'app_cost_category')]
#[Auditable(subjectType: 'cost_category')]
class CostCategory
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

    #[ORM\Column(length: 20, enumType: CostKind::class)]
    private CostKind $kind = CostKind::Other;

    /** Wie die Kosten verteilt werden, im Wortlaut der Abrechnung. */
    #[ORM\Column(length: 200, nullable: true)]
    private ?string $distributionKey = null;

    /** Eine nicht mehr gebrauchte Kostenart verschwindet aus der Auswahl, nicht aus den Daten. */
    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(Property $property, string $name, CostKind $kind = CostKind::Other)
    {
        $this->property = $property;
        $this->name = $name;
        $this->kind = $kind;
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

    public function getKind(): CostKind
    {
        return $this->kind;
    }

    public function setKind(CostKind $kind): void
    {
        $this->kind = $kind;
    }

    public function getDistributionKey(): ?string
    {
        return $this->distributionKey;
    }

    public function setDistributionKey(?string $distributionKey): void
    {
        $this->distributionKey = $distributionKey;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }
}
