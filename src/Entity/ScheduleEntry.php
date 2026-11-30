<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DayPattern;
use App\Repository\ScheduleEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Umschaltpunkt: an diesen Tagen, zu dieser Uhrzeit, auf diesen Sollwert.
 *
 * Die Uhrzeit steht als Text „HH:MM" und nicht als Zeitpunkt. Sie meint jeden Tag
 * dieselbe Uhrzeit in der Zeitzone des Objekts. Als Zeitpunkt gespeichert verschöbe sie
 * sich mit jeder Zeitumstellung um eine Stunde — und der Plan schaltete im Sommer eine
 * Stunde falsch.
 */
#[ORM\Entity(repositoryClass: ScheduleEntryRepository::class)]
#[ORM\Table(name: 'app_schedule_entry')]
class ScheduleEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: HeatingSchedule::class, inversedBy: 'entries')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?HeatingSchedule $schedule = null;

    #[ORM\Column(length: 10, enumType: DayPattern::class)]
    private DayPattern $days;

    /** Uhrzeit als „HH:MM" in der Zeitzone des Objekts. */
    #[ORM\Column(length: 5)]
    private string $time;

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2)]
    private string $celsius;

    /** Uhrzeit und Sollwert sind eine Vorgabe, einstellbar. */
    public function __construct(DayPattern $days = DayPattern::Daily, string $time = '06:00', float $celsius = 21.0)
    {
        $this->days = $days;
        $this->time = $time;
        $this->celsius = \sprintf('%.2F', $celsius);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSchedule(): ?HeatingSchedule
    {
        return $this->schedule;
    }

    public function belongsTo(HeatingSchedule $schedule): void
    {
        $this->schedule = $schedule;
    }

    public function getDays(): DayPattern
    {
        return $this->days;
    }

    public function setDays(DayPattern $days): void
    {
        $this->days = $days;
    }

    public function getTime(): string
    {
        return $this->time;
    }

    public function setTime(string $time): void
    {
        $this->time = $time;
    }

    public function getCelsius(): float
    {
        return (float) $this->celsius;
    }

    public function setCelsius(float $celsius): void
    {
        $this->celsius = \sprintf('%.2F', $celsius);
    }

    /**
     * Die Minute des Tages, zu der umgeschaltet wird.
     */
    public function minuteOfDay(): int
    {
        [$hours, $minutes] = array_pad(array_map(intval(...), explode(':', $this->time)), 2, 0);

        return $hours * 60 + $minutes;
    }
}
