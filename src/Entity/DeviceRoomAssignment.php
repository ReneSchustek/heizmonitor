<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Repository\DeviceRoomAssignmentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * In welchem Raum ein Gerät wann hing.
 *
 * Damit ändert ein Umzug die Vergangenheit nicht. Stünde der Raum an jedem Messwert,
 * müsste ein Umzug entweder Millionen Zeilen umschreiben oder die alten Werte falsch
 * zuordnen. Stünde er nur am Gerät, wären alle alten Werte nach dem Umzug plötzlich im
 * neuen Raum entstanden. Ein Zeitraum je Zuordnung löst beides.
 *
 * Ein offener Zeitraum — `validUntil` ist leer — ist der gegenwärtige.
 */
#[ORM\Entity(repositoryClass: DeviceRoomAssignmentRepository::class)]
#[ORM\Table(name: 'app_device_room_assignment')]
#[ORM\Index(name: 'idx_app_assignment_period', columns: ['device_id', 'valid_from'])]
#[Auditable(subjectType: 'device_room')]
class DeviceRoomAssignment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SmartHomeDevice $device;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Room $room;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    public function __construct(SmartHomeDevice $device, Room $room, \DateTimeImmutable $validFrom)
    {
        $this->device = $device;
        $this->room = $room;
        $this->validFrom = $validFrom;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDevice(): SmartHomeDevice
    {
        return $this->device;
    }

    public function getRoom(): Room
    {
        return $this->room;
    }

    public function getValidFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function isOpen(): bool
    {
        return null === $this->validUntil;
    }

    /**
     * Schließt den Zeitraum. Er wird dabei nicht gelöscht: Was war, bleibt.
     */
    public function endAt(\DateTimeImmutable $moment): void
    {
        $this->validUntil = $moment;
    }

    public function covers(\DateTimeImmutable $moment): bool
    {
        return $this->validFrom <= $moment && (null === $this->validUntil || $this->validUntil > $moment);
    }
}
