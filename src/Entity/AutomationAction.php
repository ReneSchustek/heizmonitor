<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AutomationActionKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Was eine Automation tut, wenn sie auslöst.
 *
 * Die Reihenfolge steht fest. „Erst das Profil, dann das Bad zwei Grad wärmer" ergibt
 * etwas anderes als umgekehrt; eine Menge ohne Ordnung wäre hier ein Zufallsgenerator.
 *
 * Der Geltungsbereich gehört zur Aktion und nicht zur Automation. Eine Automation darf
 * das Wohnzimmer wärmer und das Schlafzimmer kälter stellen; ein gemeinsamer Bereich
 * zwänge dazu, zwei Automationen für einen Vorgang anzulegen.
 */
#[ORM\Entity]
#[ORM\Table(name: 'app_automation_action')]
class AutomationAction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Automation::class, inversedBy: 'actions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Automation $automation = null;

    #[ORM\Column(length: 30, enumType: AutomationActionKind::class)]
    private AutomationActionKind $kind;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Room $room = null;

    #[ORM\ManyToOne(targetEntity: DeviceGroup::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?DeviceGroup $group = null;

    #[ORM\ManyToOne(targetEntity: HeatingProfile::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?HeatingProfile $profile = null;

    #[ORM\ManyToOne(targetEntity: NotificationChannel::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?NotificationChannel $channel = null;

    /** Grad oder Gradabstand. */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $value = null;

    #[ORM\Column]
    private int $position = 0;

    public function __construct(AutomationActionKind $kind)
    {
        $this->kind = $kind;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAutomation(): ?Automation
    {
        return $this->automation;
    }

    public function belongTo(Automation $automation, int $position): void
    {
        $this->automation = $automation;
        $this->position = $position;
    }

    public function getKind(): AutomationActionKind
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

    public function getGroup(): ?DeviceGroup
    {
        return $this->group;
    }

    public function setGroup(?DeviceGroup $group): void
    {
        $this->group = $group;
    }

    public function getProfile(): ?HeatingProfile
    {
        return $this->profile;
    }

    public function setProfile(?HeatingProfile $profile): void
    {
        $this->profile = $profile;
    }

    public function getChannel(): ?NotificationChannel
    {
        return $this->channel;
    }

    public function setChannel(?NotificationChannel $channel): void
    {
        $this->channel = $channel;
    }

    public function getValue(): ?float
    {
        return $this->value;
    }

    public function setValue(?float $value): void
    {
        $this->value = $value;
    }

    public function getPosition(): int
    {
        return $this->position;
    }
}
