<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Repository\AnomalyRuleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Regel der Auffälligkeitserkennung, wie sie für dieses Objekt gilt.
 *
 * Ohne Zeile gilt die Vorgabe. Die Schwellen stehen in den Einstellungen und sind
 * zurückhaltend gewählt; eine Zeile hier weicht davon ab, für das ganze Objekt, einen Raum
 * oder ein Gerät.
 *
 * Jede Regel ist einzeln abschaltbar. Wer eine nicht braucht, schaltet sie ab, statt
 * ihre Hinweise zu überlesen. Überlesene Hinweise sind der Anfang davon, alle zu überlesen —
 * und dann fällt auch der eine wichtige durch.
 *
 * Der engste Geltungsbereich gewinnt. Eine Regel für ein Gerät schlägt die für seinen
 * Raum, und die schlägt die für das Objekt; sonst müsste man für eine Ausnahme die
 * allgemeine Regel abschalten.
 *
 * In der Datenbank steht die Eindeutigkeit mit NULLS NOT DISTINCT: Raum und Gerät sind oft
 * leer, und ohne die Option wären beliebig viele gleiche Regeln erlaubt. Das Attribut kann
 * die Option nicht ausdrücken; ein Vorschlag von migrations:diff, sie zu streichen, ist falsch.
 */
#[ORM\Entity(repositoryClass: AnomalyRuleRepository::class)]
#[ORM\Table(name: 'app_anomaly_rule')]
#[ORM\UniqueConstraint(name: 'uniq_anomaly_rule_scope', columns: ['property_id', 'kind', 'room_id', 'device_id'])]
#[Auditable(subjectType: 'anomaly_rule')]
class AnomalyRule
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    #[ORM\Column(length: 40, enumType: AnomalyKind::class)]
    private AnomalyKind $kind;

    /** Leer heißt: für das ganze Objekt. */
    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Room $room = null;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?SmartHomeDevice $device = null;

    #[ORM\Column]
    private bool $active = true;

    /** Die abweichende Schwelle. Leer heißt: die Einstellung gilt. */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $threshold = null;

    /** Der abweichende Schweregrad. Leer heißt: der Vorgabewert der Art gilt. */
    #[ORM\Column(length: 20, nullable: true, enumType: FindingSeverity::class)]
    private ?FindingSeverity $severity = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(Property $property, AnomalyKind $kind)
    {
        $this->property = $property;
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

    public function getKind(): AnomalyKind
    {
        return $this->kind;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function setRoom(?Room $room): void
    {
        $this->room = $room;
    }

    public function getDevice(): ?SmartHomeDevice
    {
        return $this->device;
    }

    public function setDevice(?SmartHomeDevice $device): void
    {
        $this->device = $device;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getThreshold(): ?float
    {
        return $this->threshold;
    }

    public function setThreshold(?float $threshold): void
    {
        $this->threshold = $threshold;
    }

    public function getSeverity(): ?FindingSeverity
    {
        return $this->severity;
    }

    public function setSeverity(?FindingSeverity $severity): void
    {
        $this->severity = $severity;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    /**
     * Wie eng diese Regel gefasst ist — je höher, desto spezieller.
     */
    public function precision(): int
    {
        return match (true) {
            $this->device instanceof SmartHomeDevice => 2,
            $this->room instanceof Room => 1,
            default => 0,
        };
    }
}
