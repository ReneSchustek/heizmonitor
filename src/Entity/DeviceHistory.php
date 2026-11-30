<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\ValueOrigin;
use App\Repository\DeviceHistoryRepository;
use App\ValueObject\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Das Tauschprotokoll eines Gerätewechsels.
 *
 * Es hält fest, was aus den Zeiträumen allein nicht hervorgeht. Dass ein Gerät ausgebaut
 * und ein anderes eingebaut wurde, steht an den Geräten. Dass das eine das andere ersetzt
 * hat, steht hier — und mit ihm die beiden Zählerstände zum Zeitpunkt der Übergabe. Ohne
 * diesen Satz ließe sich ein Wechsel nicht von zwei Heizkörpern unterscheiden, von denen
 * einer stillgelegt und Monate später ein zweiter ergänzt wurde.
 *
 * Der Raum steht dabei, obwohl er an den Geräten hängt. Die Zuordnung eines
 * Erfassungsgeräts zu einem Raum lässt sich später ändern; wo der Tausch stattgefunden hat,
 * lässt sich nicht ändern. Das ist keine Verdopplung, sondern der Unterschied zwischen einer
 * Zuordnung und einem Ereignis.
 *
 * Die Stände werden nicht verrechnet. Endstand des alten und Startstand des neuen Geräts
 * stehen nebeneinander; sie zu einer Zahl zusammenzuziehen nähme dem Prüfenden genau die
 * Angabe, an der sich ein falsch übertragener Stand zeigt.
 */
#[ORM\Entity(repositoryClass: DeviceHistoryRepository::class)]
#[ORM\Table(name: 'app_device_history')]
#[ORM\UniqueConstraint(name: 'uniq_device_history_pair', columns: ['removed_device_id', 'installed_device_id'])]
#[ORM\Index(name: 'idx_device_history_room', columns: ['room_id', 'changed_on'])]
#[Auditable(subjectType: 'device_history')]
class DeviceHistory
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Wo der Tausch stattgefunden hat — leer, solange kein Raum zugeordnet ist. */
    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Room $room = null;

    #[ORM\ManyToOne(targetEntity: MeterDevice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private MeterDevice $removedDevice;

    #[ORM\ManyToOne(targetEntity: MeterDevice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private MeterDevice $installedDevice;

    /** Der Stand, mit dem das alte Gerät abgegeben wurde. */
    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3, nullable: true)]
    private ?string $removedEndValue = null;

    /** Der Stand, mit dem das neue Gerät angefangen hat — üblicherweise null. */
    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3, nullable: true)]
    private ?string $installedStartValue = null;

    /** Der Tag des Tauschs — ab ihm zählt das neue Gerät. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $changedOn;

    #[ORM\Column(length: 20, enumType: ValueOrigin::class)]
    private ValueOrigin $origin = ValueOrigin::Manual;

    #[ORM\ManyToOne(targetEntity: BillingDocumentValue::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?BillingDocumentValue $source = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(MeterDevice $removedDevice, MeterDevice $installedDevice, \DateTimeImmutable $changedOn)
    {
        $this->removedDevice = $removedDevice;
        $this->installedDevice = $installedDevice;
        $this->changedOn = $changedOn->setTime(0, 0);
        $this->room = $removedDevice->getRoom() ?? $installedDevice->getRoom();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function setRoom(?Room $room): void
    {
        $this->room = $room;
    }

    public function getRemovedDevice(): MeterDevice
    {
        return $this->removedDevice;
    }

    public function getInstalledDevice(): MeterDevice
    {
        return $this->installedDevice;
    }

    public function getRemovedEndValue(): ?Quantity
    {
        return null === $this->removedEndValue ? null : Quantity::of($this->removedEndValue, $this->removedDevice->getKind()->unit());
    }

    public function setRemovedEndValue(?Quantity $value): void
    {
        $this->removedEndValue = $value?->amount;
    }

    public function getInstalledStartValue(): ?Quantity
    {
        return null === $this->installedStartValue ? null : Quantity::of($this->installedStartValue, $this->installedDevice->getKind()->unit());
    }

    public function setInstalledStartValue(?Quantity $value): void
    {
        $this->installedStartValue = $value?->amount;
    }

    public function getChangedOn(): \DateTimeImmutable
    {
        return $this->changedOn;
    }

    public function setChangedOn(\DateTimeImmutable $changedOn): void
    {
        $this->changedOn = $changedOn->setTime(0, 0);
    }

    public function getOrigin(): ValueOrigin
    {
        return $this->origin;
    }

    public function setOrigin(ValueOrigin $origin): void
    {
        $this->origin = $origin;
    }

    public function getSource(): ?BillingDocumentValue
    {
        return $this->source;
    }

    public function setSource(BillingDocumentValue $source): void
    {
        $this->source = $source;
        $this->origin = ValueOrigin::Imported;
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
