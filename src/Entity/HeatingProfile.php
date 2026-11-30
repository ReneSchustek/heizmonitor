<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\AbsenceBehaviour;
use App\Enum\WindowBehaviour;
use App\Repository\HeatingProfileRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein benannter Satz aus Sollwert, Zeitplan und Verhalten — „Komfort", „Nacht", „Abwesend".
 *
 * Die mitgelieferten Profile sind Vorschläge, keine festen Größen. Sie werden angelegt,
 * wenn jemand sie haben will, und lassen sich ändern und löschen wie jedes andere. Fest
 * verdrahtete Werte wären eine Behauptung darüber, was jemand als angenehm empfindet.
 *
 * Ein Profil anzuwenden ist eine gewöhnliche Steueraktion — mit Vorschau, Bestätigung
 * und Eintrag in der Historie.
 */
#[ORM\Entity(repositoryClass: HeatingProfileRepository::class)]
#[ORM\Table(name: 'app_heating_profile')]
#[Auditable(subjectType: 'heating_profile')]
class HeatingProfile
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

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2)]
    private string $celsius;

    /** Der Zeitplan, der zu diesem Profil gehört. Leer heißt: nur ein Sollwert. */
    #[ORM\ManyToOne(targetEntity: HeatingSchedule::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?HeatingSchedule $schedule = null;

    // Der Spaltenname ist ausgeschrieben: „window" ist in PostgreSQL ein Schlüsselwort.
    #[ORM\Column(name: 'window_behaviour', length: 20, enumType: WindowBehaviour::class)]
    private WindowBehaviour $window = WindowBehaviour::Ignore;

    #[ORM\Column(name: 'absence_behaviour', length: 20, enumType: AbsenceBehaviour::class)]
    private AbsenceBehaviour $absence = AbsenceBehaviour::Ignore;

    /** Die 21 Grad sind eine Vorgabe, einstellbar. */
    public function __construct(Property $property, string $name, float $celsius = 21.0)
    {
        $this->property = $property;
        $this->name = $name;
        $this->celsius = \sprintf('%.2F', $celsius);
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

    public function getCelsius(): float
    {
        return (float) $this->celsius;
    }

    public function setCelsius(float $celsius): void
    {
        $this->celsius = \sprintf('%.2F', $celsius);
    }

    public function getSchedule(): ?HeatingSchedule
    {
        return $this->schedule;
    }

    public function setSchedule(?HeatingSchedule $schedule): void
    {
        $this->schedule = $schedule;
    }

    public function getWindow(): WindowBehaviour
    {
        return $this->window;
    }

    public function setWindow(WindowBehaviour $window): void
    {
        $this->window = $window;
    }

    public function getAbsence(): AbsenceBehaviour
    {
        return $this->absence;
    }

    public function setAbsence(AbsenceBehaviour $absence): void
    {
        $this->absence = $absence;
    }
}
