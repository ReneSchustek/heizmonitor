<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ForecastCheckpoint;
use App\Enum\ForecastConfidence;
use App\Repository\ForecastRecordRepository;
use App\ValueObject\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Was ein Hochrechnungsverfahren zu einem bestimmten Stand der Periode gesagt hat.
 *
 * Eine Prognose, die niemand festgehalten hat, lässt sich nicht bewerten. Beim Abschluss
 * einer Periode wird der Zwischenstand durch den abgerechneten Wert ersetzt; die Grundlage,
 * auf der das Verfahren gerechnet hat, ist dann fort. Rückwirkend nachzurechnen, was ein
 * Verfahren „nach einem Drittel" gesagt hätte, hieße den Zwischenstand zu erfinden.
 *
 * Es wird nur mitgeschrieben, nie überschrieben. Was einmal prognostiziert wurde, bleibt
 * stehen — auch und gerade dann, wenn es danebenlag. Eine Bewertung, die ihre eigenen
 * Fehlschläge nachträglich glättet, ist keine.
 *
 * Ohne Raum gilt der Eintrag für die ganze Einheit. Die Einheit ist keine Summe ihrer Räume
 * (siehe `ForecastOverview`), deshalb steht sie mit einer eigenen Zeile da.
 *
 * In der Datenbank steht die Eindeutigkeit mit NULLS NOT DISTINCT: Die Einheit als Ganzes
 * hat keinen Raum, und ohne die Option entstünde je Lauf eine weitere Zeile. Das Attribut
 * kann die Option nicht ausdrücken; ein Vorschlag von migrations:diff, sie zu streichen,
 * ist falsch.
 */
#[ORM\Entity(repositoryClass: ForecastRecordRepository::class)]
#[ORM\Table(name: 'app_forecast_record')]
#[ORM\UniqueConstraint(name: 'uniq_forecast_record_scope', columns: ['period_id', 'room_id', 'checkpoint', 'method'])]
#[ORM\Index(name: 'idx_forecast_record_period', columns: ['period_id'])]
class ForecastRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: BillingPeriod::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private BillingPeriod $period;

    /** Leer heißt: die ganze Einheit. */
    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Room $room = null;

    #[ORM\Column(length: 20, enumType: ForecastCheckpoint::class)]
    private ForecastCheckpoint $checkpoint;

    /** Der Schlüssel des Verfahrens — er bleibt lesbar, auch wenn die Klasse verschwindet. */
    #[ORM\Column(length: 40)]
    private string $method;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3)]
    private string $value;

    /** Die Einheit der Menge; leer bei einem dimensionslosen Zählwert. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $valueUnit = null;

    #[ORM\Column(length: 10, enumType: ForecastConfidence::class)]
    private ForecastConfidence $confidence;

    #[ORM\Column]
    private int $supportPoints;

    /** Der Tag, an dem die Hochrechnung entstand — die Grundlage ihrer Bewertung. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $recordedOn;

    public function __construct(
        BillingPeriod $period,
        ?Room $room,
        ForecastCheckpoint $checkpoint,
        string $method,
        Quantity $value,
        ForecastConfidence $confidence,
        int $supportPoints,
        \DateTimeImmutable $recordedOn,
    ) {
        $this->period = $period;
        $this->room = $room;
        $this->checkpoint = $checkpoint;
        $this->method = $method;
        $this->value = $value->amount;
        $this->valueUnit = $value->unit;
        $this->confidence = $confidence;
        $this->supportPoints = $supportPoints;
        $this->recordedOn = $recordedOn->setTime(0, 0);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPeriod(): BillingPeriod
    {
        return $this->period;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function getCheckpoint(): ForecastCheckpoint
    {
        return $this->checkpoint;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getValue(): Quantity
    {
        return Quantity::of($this->value, $this->valueUnit);
    }

    public function getConfidence(): ForecastConfidence
    {
        return $this->confidence;
    }

    public function getSupportPoints(): int
    {
        return $this->supportPoints;
    }

    public function getRecordedOn(): \DateTimeImmutable
    {
        return $this->recordedOn;
    }
}
