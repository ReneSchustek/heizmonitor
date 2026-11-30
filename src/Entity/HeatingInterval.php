<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DetectionStage;
use App\Repository\HeatingIntervalRepository;
use App\ValueObject\DetectedInterval;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Zeitraum, in dem ein Heizkörper gearbeitet hat.
 *
 * Er ist abgeleitet, nicht gemessen. Aus einzelnen Messpunkten wird ein Zeitraum; wie
 * das geschieht, steht in `HeatingDetector`. Deshalb trägt jedes Intervall die Stufe, auf
 * die sich die Erkennung gestützt hat, und die Fassung des Verfahrens: Ein Intervall aus
 * dem Vergleich von Ist und Soll ist schwächer belegt als eines aus einer Zustandsmeldung.
 *
 * Der Raum steht hier fest. Anders als am Messwert, wo er sich aus der Zuordnung zum
 * Messzeitpunkt ergibt, ist er hier festgehalten — das Intervall beschreibt einen Zeitraum,
 * und der Raum von damals gehört dazu.
 *
 * Ein laufendes Intervall hat kein Ende. Es wird beim nächsten Lauf fortgeschrieben.
 *
 * Je Gerät und Beginn gibt es genau ein Intervall; damit ist eine wiederholte Berechnung
 * eine Aktualisierung und keine Dublette.
 */
#[ORM\Entity(repositoryClass: HeatingIntervalRepository::class)]
#[ORM\Table(name: 'app_heating_interval')]
#[ORM\UniqueConstraint(name: 'uniq_app_interval_start', columns: ['device_id', 'started_at'])]
#[ORM\Index(name: 'idx_app_interval_room_day', columns: ['room_id', 'started_at'])]
class HeatingInterval
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SmartHomeDevice $device;

    /** Der Raum, in dem das Gerät während des Intervalls hing. */
    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Room $room = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    /** `null` heißt: läuft noch. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endedAt = null;

    /**
     * Die Dauer in Sekunden, mitgeführt statt gerechnet: Eine Tagessumme über tausend
     * Intervalle soll die Datenbank addieren können, ohne jede Zeile anzufassen.
     */
    #[ORM\Column(nullable: true)]
    private ?int $seconds = null;

    #[ORM\Column(length: 20, enumType: DetectionStage::class)]
    private DetectionStage $stage;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    private ?string $targetAverage = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    private ?string $temperatureStart = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    private ?string $temperatureEnd = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    private ?string $valveAverage = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    private ?string $valveMaximum = null;

    /** Ob das Intervall an einer Datenlücke abbrach statt an einem gemeldeten Ende. */
    #[ORM\Column]
    private bool $interrupted = false;

    #[ORM\Column(length: 10)]
    private string $algorithm;

    public function __construct(
        SmartHomeDevice $device,
        ?Room $room,
        DetectedInterval $detected,
        string $algorithm,
    ) {
        $this->device = $device;
        $this->room = $room;
        $this->algorithm = $algorithm;
        $this->startedAt = $detected->startedAt;
        $this->stage = $detected->stage;
        $this->apply($detected);
    }

    /**
     * Übernimmt das Ergebnis einer neuen Erkennung. Der Beginn bleibt, was er war — er ist
     * der Schlüssel, über den das Intervall wiedergefunden wird.
     */
    public function apply(DetectedInterval $detected): void
    {
        $this->endedAt = $detected->endedAt;
        $this->seconds = $detected->seconds();
        $this->interrupted = $detected->interrupted;
        $this->targetAverage = self::decimal($detected->targetAverage);
        $this->temperatureStart = self::decimal($detected->temperatureStart);
        $this->temperatureEnd = self::decimal($detected->temperatureEnd);
        $this->valveAverage = self::decimal($detected->valveAverage);
        $this->valveMaximum = self::decimal($detected->valveMaximum);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDevice(): SmartHomeDevice
    {
        return $this->device;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function getSeconds(): ?int
    {
        return $this->seconds;
    }

    public function isRunning(): bool
    {
        return null === $this->endedAt;
    }

    public function getStage(): DetectionStage
    {
        return $this->stage;
    }

    public function getTargetAverage(): ?float
    {
        return null === $this->targetAverage ? null : (float) $this->targetAverage;
    }

    public function getTemperatureStart(): ?float
    {
        return null === $this->temperatureStart ? null : (float) $this->temperatureStart;
    }

    public function getTemperatureEnd(): ?float
    {
        return null === $this->temperatureEnd ? null : (float) $this->temperatureEnd;
    }

    public function getValveAverage(): ?float
    {
        return null === $this->valveAverage ? null : (float) $this->valveAverage;
    }

    public function getValveMaximum(): ?float
    {
        return null === $this->valveMaximum ? null : (float) $this->valveMaximum;
    }

    public function isInterrupted(): bool
    {
        return $this->interrupted;
    }

    public function getAlgorithm(): string
    {
        return $this->algorithm;
    }

    private static function decimal(?float $value): ?string
    {
        return null === $value ? null : \sprintf('%.2F', $value);
    }
}
