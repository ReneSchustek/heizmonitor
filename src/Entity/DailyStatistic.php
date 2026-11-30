<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DailyStatisticRepository;
use App\ValueObject\StatisticValues;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Die Kennzahlen eines Tages — je Gerät oder je Raum.
 *
 * Sie entstehen laufend und nicht erst beim Löschen. Wer sie erst beim Ablauf der Frist
 * erzeugt, hat für jeden Rechenfehler genau einen Versuch: Die Eingangsdaten sind danach
 * fort. Deshalb laufen sie jede Nacht mit, und die Rohdaten liegen noch monatelang daneben.
 *
 * Sie unterliegen der Aufbewahrungsfrist nicht. Die Frist gilt für Messwerte; ein
 * Jahresvergleich soll auch dann noch möglich sein, wenn die Rohdaten von damals längst
 * gelöscht sind.
 *
 * Entweder das Gerät oder der Raum ist gesetzt, nie beides: Ein Satz beantwortet entweder
 * „was hat dieses Gerät gemessen" oder „wie war es in diesem Raum".
 *
 * Je Gerät und Tag sowie je Raum und Tag gibt es genau eine Zeile; ein zweiter Lauf für
 * denselben Tag ist damit eine Aktualisierung und keine Dublette.
 */
#[ORM\Entity(repositoryClass: DailyStatisticRepository::class)]
#[ORM\Table(name: 'app_daily_statistic')]
#[ORM\UniqueConstraint(name: 'uniq_app_daily_device', columns: ['device_id', 'day'])]
#[ORM\UniqueConstraint(name: 'uniq_app_daily_room', columns: ['room_id', 'day'])]
#[ORM\Index(name: 'idx_app_daily_day', columns: ['day'])]
class DailyStatistic
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Der Tag in der Zeitzone des Objekts, nicht in UTC. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $day;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?SmartHomeDevice $device = null;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Room $room = null;

    #[ORM\Embedded(class: StatisticValues::class, columnPrefix: false)]
    private StatisticValues $values;

    /**
     * Die Fassung des Verfahrens. Ändert sich die Formel, sind alte Sätze als „nach altem
     * Verfahren" erkennbar — sonst stünden zwei verschieden gerechnete Zahlen
     * nebeneinander, ohne dass jemand es sähe.
     */
    #[ORM\Column(length: 10)]
    private string $algorithm;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $computedAt;

    public function __construct(
        \DateTimeImmutable $day,
        StatisticValues $values,
        string $algorithm,
        \DateTimeImmutable $computedAt,
        ?SmartHomeDevice $device = null,
        ?Room $room = null,
    ) {
        $this->day = $day;
        $this->values = $values;
        $this->algorithm = $algorithm;
        $this->computedAt = $computedAt;
        $this->device = $device;
        $this->room = $room;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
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

    public function getAlgorithm(): string
    {
        return $this->algorithm;
    }

    public function getComputedAt(): \DateTimeImmutable
    {
        return $this->computedAt;
    }
}
