<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MonthlyStatisticRepository;
use App\ValueObject\StatisticValues;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Die Kennzahlen eines Monats — je Gerät oder je Raum.
 *
 * Aus den Tageswerten gerechnet, nicht erneut aus den Rohdaten. Zwei Wege zur selben
 * Zahl driften auseinander, sobald einer von beiden geändert wird; und der Monatswert soll
 * auch dann noch entstehen, wenn die Rohdaten des Monats längst gelöscht sind.
 *
 * Der Median ist der Median der Tagesmediane. Der Median aller Messpunkte eines Monats
 * lässt sich aus Tageswerten nicht bilden — dafür müssten die Rohdaten ein zweites Mal
 * gelesen werden, und irgendwann gibt es sie nicht mehr. Die Zahl heißt deshalb, was sie
 * ist.
 */
#[ORM\Entity(repositoryClass: MonthlyStatisticRepository::class)]
#[ORM\Table(name: 'app_monthly_statistic')]
#[ORM\UniqueConstraint(name: 'uniq_app_monthly_device', columns: ['device_id', 'month'])]
#[ORM\UniqueConstraint(name: 'uniq_app_monthly_room', columns: ['room_id', 'month'])]
class MonthlyStatistic
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Der erste Tag des Monats, in der Zeitzone des Objekts. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $month;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?SmartHomeDevice $device = null;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Room $room = null;

    #[ORM\Embedded(class: StatisticValues::class, columnPrefix: false)]
    private StatisticValues $values;

    /**
     * Aus wie vielen Tagen der Monatswert entstanden ist. Ein Monatsmittel aus drei Tagen
     * ist etwas anderes als eines aus dreißig.
     */
    #[ORM\Column]
    private int $days;

    #[ORM\Column(length: 10)]
    private string $algorithm;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $computedAt;

    public function __construct(
        \DateTimeImmutable $month,
        StatisticValues $values,
        int $days,
        string $algorithm,
        \DateTimeImmutable $computedAt,
        ?SmartHomeDevice $device = null,
        ?Room $room = null,
    ) {
        $this->month = $month;
        $this->values = $values;
        $this->days = $days;
        $this->algorithm = $algorithm;
        $this->computedAt = $computedAt;
        $this->device = $device;
        $this->room = $room;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMonth(): \DateTimeImmutable
    {
        return $this->month;
    }

    public function getDevice(): ?SmartHomeDevice
    {
        return $this->device;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function getValues(): StatisticValues
    {
        return $this->values;
    }

    public function getDays(): int
    {
        return $this->days;
    }

    public function getAlgorithm(): string
    {
        return $this->algorithm;
    }

    public function getComputedAt(): \DateTimeImmutable
    {
        return $this->computedAt;
    }
}
