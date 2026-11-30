<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Repository\DeviceGroupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine frei geschnittene Gruppe von Geräten und Räumen.
 *
 * Ein Raum in der Gruppe folgt dem Raum. Kommt dort ein Thermostat hinzu, ist es dabei —
 * ohne dass jemand die Gruppe nachpflegt. Eine Aufzählung einzelner Geräte tut das nicht,
 * und genau deshalb gibt es beide Arten von Mitgliedschaft.
 *
 * Sie hat mit den Gruppen der Anlage nichts zu tun. Es gibt keine Übernahme und keinen
 * Abgleich: Zwei Wahrheiten über dieselbe Frage laufen auseinander, und niemand wüsste
 * danach, welche gilt.
 *
 * Ein Gerät darf in beliebig vielen Gruppen sein; bei einer Aktion wird es trotzdem genau
 * einmal angesprochen.
 */
#[ORM\Entity(repositoryClass: DeviceGroupRepository::class)]
#[ORM\Table(name: 'app_device_group')]
#[Auditable(subjectType: 'device_group')]
class DeviceGroup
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

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** @var Collection<int, Room> */
    #[ORM\ManyToMany(targetEntity: Room::class)]
    #[ORM\JoinTable(name: 'app_device_group_room')]
    private Collection $rooms;

    /** @var Collection<int, SmartHomeDevice> */
    #[ORM\ManyToMany(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinTable(name: 'app_device_group_device')]
    private Collection $devices;

    public function __construct(Property $property, string $name)
    {
        $this->property = $property;
        $this->name = $name;
        $this->rooms = new ArrayCollection();
        $this->devices = new ArrayCollection();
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    /**
     * @return Collection<int, Room>
     */
    public function getRooms(): Collection
    {
        return $this->rooms;
    }

    /**
     * @return Collection<int, SmartHomeDevice>
     */
    public function getDevices(): Collection
    {
        return $this->devices;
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

    public function isEmpty(): bool
    {
        return $this->rooms->isEmpty() && $this->devices->isEmpty();
    }
}
