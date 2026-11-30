<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MeasurementMetric;
use App\Enum\ValueOrigin;
use App\Repository\MeasurementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein gemessener Wert zu einem Zeitpunkt.
 *
 * Schmal geschnitten, weil die Größenordnung es verlangt. Fünf-Minuten-Takt, zwanzig
 * Geräte, sechs Metriken sind rund zwölf Millionen Zeilen im Jahr. Jede zusätzliche Spalte
 * kostet dort echten Platz und echte Zeit — deshalb steht hier Gerät, Zeitpunkt, Metrik,
 * Wert, Einheit und Herkunft, und sonst nichts.
 *
 * Der Raum steht bewusst nicht dabei. Er hängt am Gerät, und ein Gerät kann umziehen.
 * Stünde er hier, wäre er eine Behauptung über den Zeitpunkt der Messung, die nach dem
 * ersten Umzug nicht mehr stimmt. Welcher Raum es damals war, steht in
 * `DeviceRoomAssignment`.
 *
 * Ein Messwert wird nie verändert und nie überschrieben. Es gibt dafür keine Methode;
 * die Anwendung kennt keinen Weg, einen bereits geschriebenen Wert anzufassen. Deshalb
 * trägt die Klasse auch kein Änderungsprotokoll — ein Protokoll über Millionen
 * unveränderter Zeilen sagt nichts aus.
 *
 * Derselbe Punkt zweimal ist derselbe Punkt: Der eindeutige Schlüssel über Gerät, Metrik
 * und Zeitpunkt macht eine doppelt zugestellte Nachricht wirkungslos und ist zugleich der
 * Index, über den jede Zeitreihe gelesen wird. Der Index auf dem Zeitpunkt allein dient dem
 * Löschen alter Rohdaten, das nur nach dem Alter fragt und nicht nach dem Gerät.
 */
#[ORM\Entity(repositoryClass: MeasurementRepository::class)]
#[ORM\Table(name: 'app_measurement')]
#[ORM\UniqueConstraint(name: 'uniq_app_measurement_point', columns: ['device_id', 'metric', 'measured_at'])]
#[ORM\Index(name: 'idx_app_measurement_age', columns: ['measured_at'])]
class Measurement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SmartHomeDevice $device;

    /** Der Zeitpunkt der Messung, nicht der des Schreibens. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $measuredAt;

    #[ORM\Column(length: 20, enumType: MeasurementMetric::class)]
    private MeasurementMetric $metric;

    /**
     * Als Festkommazahl und nicht als Fließkommazahl: Ein Zählerstand, der über Jahre
     * summiert wird, darf sich nicht durch Rundung verschieben.
     */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 3)]
    private string $value;

    #[ORM\Column(length: 10)]
    private string $unit;

    #[ORM\Column(length: 20, enumType: ValueOrigin::class)]
    private ValueOrigin $origin;

    public function __construct(
        SmartHomeDevice $device,
        \DateTimeImmutable $measuredAt,
        MeasurementMetric $metric,
        float $value,
        ValueOrigin $origin = ValueOrigin::Measured,
    ) {
        $this->device = $device;
        $this->measuredAt = self::toWholeSeconds($measuredAt);
        $this->metric = $metric;
        $this->value = \sprintf('%.3F', $value);
        $this->unit = $metric->unit();
        $this->origin = $origin;
    }

    /**
     * Der Zeitpunkt auf ganze Sekunden.
     *
     * Die Spalte führt keine Bruchteile; eine Suche mit Mikrosekunden fände deshalb nie
     * einen vorhandenen Wert, und die Prüfung auf Doppelte liefe ins Leere. Gekürzt wird
     * an dieser einen Stelle — beim Schreiben wie beim Suchen.
     */
    public static function toWholeSeconds(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTime(
            (int) $moment->format('G'),
            (int) $moment->format('i'),
            (int) $moment->format('s'),
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDevice(): SmartHomeDevice
    {
        return $this->device;
    }

    public function getMeasuredAt(): \DateTimeImmutable
    {
        return $this->measuredAt;
    }

    public function getMetric(): MeasurementMetric
    {
        return $this->metric;
    }

    public function getValue(): float
    {
        return (float) $this->value;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function getOrigin(): ValueOrigin
    {
        return $this->origin;
    }
}
