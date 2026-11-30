<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AutomationConditionKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine zusätzliche Einschränkung einer Automation.
 *
 * Alle Bedingungen müssen zutreffen. Ein „oder" wäre ein zweites Regelwerk in einem
 * Formular; wer es braucht, legt eine zweite Automation an — und sieht dann auch in der
 * Historie, welche der beiden geschaltet hat.
 */
#[ORM\Entity]
#[ORM\Table(name: 'app_automation_condition')]
class AutomationCondition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Automation::class, inversedBy: 'conditions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Automation $automation = null;

    #[ORM\Column(length: 30, enumType: AutomationConditionKind::class)]
    private AutomationConditionKind $kind;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Room $room = null;

    /** Ein Grenzwert in Grad. */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $value = null;

    /** Beginn und Ende eines Uhrzeitfensters, als Stunden. */
    #[ORM\Column(nullable: true)]
    private ?int $fromHour = null;

    #[ORM\Column(nullable: true)]
    private ?int $untilHour = null;

    /**
     * Wochentage von 1 für Montag bis 7 für Sonntag. Leer heißt: jeder Tag.
     *
     * @var list<int>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $weekdays = [];

    #[ORM\Column]
    private int $position = 0;

    public function __construct(AutomationConditionKind $kind)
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

    public function getKind(): AutomationConditionKind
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

    public function getValue(): ?float
    {
        return $this->value;
    }

    public function setValue(?float $value): void
    {
        $this->value = $value;
    }

    public function getFromHour(): ?int
    {
        return $this->fromHour;
    }

    public function setFromHour(?int $hour): void
    {
        $this->fromHour = null === $hour ? null : min(23, max(0, $hour));
    }

    public function getUntilHour(): ?int
    {
        return $this->untilHour;
    }

    public function setUntilHour(?int $hour): void
    {
        $this->untilHour = null === $hour ? null : min(23, max(0, $hour));
    }

    /**
     * @return list<int>
     */
    public function getWeekdays(): array
    {
        return $this->weekdays;
    }

    /**
     * @param list<int> $weekdays
     */
    public function setWeekdays(array $weekdays): void
    {
        $days = array_values(array_unique(array_filter($weekdays, static fn (int $day): bool => $day >= 1 && $day <= 7)));
        sort($days);

        $this->weekdays = $days;
    }

    public function getPosition(): int
    {
        return $this->position;
    }
}
