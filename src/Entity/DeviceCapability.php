<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\Capability;
use App\Repository\DeviceCapabilityRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Was ein bestimmtes Gerät kann.
 *
 * Gespeichert und nicht abgeleitet. Aus einem Modellnamen zu schließen, was ein Gerät
 * beherrscht, geht so lange gut, bis derselbe Name mit anderer Firmware etwas anderes kann.
 * Gefragt wird vor jedem Steuerbefehl — und die Antwort steht hier.
 *
 * Als eigene Zeile und nicht als Liste in einer Spalte: So lässt sich nach Geräten fragen,
 * die etwas Bestimmtes können, ohne jede Zeile zu lesen.
 */
#[ORM\Entity(repositoryClass: DeviceCapabilityRepository::class)]
#[ORM\Table(name: 'app_device_capability')]
#[ORM\UniqueConstraint(name: 'uniq_app_device_capability', columns: ['device_id', 'capability'])]
#[Auditable(subjectType: 'device_capability')]
class DeviceCapability
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class, inversedBy: 'capabilities')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SmartHomeDevice $device;

    #[ORM\Column(length: 40, enumType: Capability::class)]
    private Capability $capability;

    public function __construct(SmartHomeDevice $device, Capability $capability)
    {
        $this->device = $device;
        $this->capability = $capability;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDevice(): SmartHomeDevice
    {
        return $this->device;
    }

    public function getCapability(): Capability
    {
        return $this->capability;
    }
}
