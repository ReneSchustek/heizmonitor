<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WeatherMeasurementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Das Wetter eines Tages an einem Objekt.
 *
 * Ein Tag wird genau einmal geführt. Ein zweiter Abruf ersetzt den Wert und vermerkt
 * das; zwei Sätze über denselben Tag ergäben in jeder Summe die doppelte Kälte.
 *
 * Die Heizgradtage stehen mit ihren Grenzwerten dabei. Zwei Zahlen aus verschiedenen
 * Heizgrenzen sind nicht vergleichbar, und wer die Einstellung später ändert, muss an der
 * alten Zahl sehen, womit sie gerechnet wurde.
 *
 * Die Herkunft steht dabei. Ein Verbrauch, der gegen eine Außentemperatur gestellt wird,
 * ist nur so belastbar wie die Angabe, woher diese Temperatur kommt.
 *
 * Die Koordinaten stehen hier nicht. Sie gehören zum Objekt; sie an jedem Tageswert zu
 * wiederholen streute eine Anschrift über die halbe Datenbank.
 */
#[ORM\Entity(repositoryClass: WeatherMeasurementRepository::class)]
#[ORM\Table(name: 'app_weather_measurement')]
// Der eindeutige Zugriff trägt zugleich die Bereichsabfrage: Ein zweiter Index über
// dieselben Spalten kostete Schreiblast, ohne eine Abfrage zu beschleunigen.
#[ORM\UniqueConstraint(name: 'uniq_weather_measurement_day', columns: ['property_id', 'day'])]
class WeatherMeasurement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $day;

    #[ORM\Column(type: Types::FLOAT)]
    private float $mean;

    #[ORM\Column(type: Types::FLOAT)]
    private float $minimum;

    #[ORM\Column(type: Types::FLOAT)]
    private float $maximum;

    /** Die Heizgradtage dieses Tages — 0 an einem Tag über der Heizgrenze. */
    #[ORM\Column(type: Types::FLOAT)]
    private float $degreeDays;

    /** Die Heizgrenztemperatur, mit der gerechnet wurde. */
    #[ORM\Column(type: Types::FLOAT)]
    private float $heatingLimit;

    /** Die Raumbezugstemperatur, mit der gerechnet wurde. */
    #[ORM\Column(type: Types::FLOAT)]
    private float $reference;

    #[ORM\Column(length: 60)]
    private string $source;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $fetchedAt;

    /** Wann der Tag zuletzt ersetzt wurde. `null` heißt: einmal abgerufen und unverändert. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $replacedAt = null;

    public function __construct(
        Property $property,
        \DateTimeImmutable $day,
        float $mean,
        float $minimum,
        float $maximum,
        string $source,
        \DateTimeImmutable $fetchedAt,
    ) {
        $this->property = $property;
        $this->day = $day->setTime(0, 0);
        $this->mean = $mean;
        $this->minimum = $minimum;
        $this->maximum = $maximum;
        $this->source = $source;
        $this->fetchedAt = $fetchedAt;
        $this->degreeDays = 0.0;
        $this->heatingLimit = 0.0;
        $this->reference = 0.0;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
    }

    public function getMean(): float
    {
        return $this->mean;
    }

    public function getMinimum(): float
    {
        return $this->minimum;
    }

    public function getMaximum(): float
    {
        return $this->maximum;
    }

    public function getDegreeDays(): float
    {
        return $this->degreeDays;
    }

    public function getHeatingLimit(): float
    {
        return $this->heatingLimit;
    }

    public function getReference(): float
    {
        return $this->reference;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getFetchedAt(): \DateTimeImmutable
    {
        return $this->fetchedAt;
    }

    public function getReplacedAt(): ?\DateTimeImmutable
    {
        return $this->replacedAt;
    }

    public function wasReplaced(): bool
    {
        return $this->replacedAt instanceof \DateTimeImmutable;
    }

    /**
     * Trägt die gerechneten Heizgradtage samt ihrer Grenzwerte ein.
     *
     * Sie stehen an der Messung und werden nicht bei jeder Anzeige neu gerechnet: Wer die
     * Einstellung ändert, soll an den alten Zahlen sehen, womit sie entstanden sind.
     */
    public function setDegreeDays(float $degreeDays, float $heatingLimit, float $reference): void
    {
        $this->degreeDays = $degreeDays;
        $this->heatingLimit = $heatingLimit;
        $this->reference = $reference;
    }

    /**
     * Ersetzt die Werte eines erneut abgerufenen Tages.
     *
     * Der Vorgang wird vermerkt. Ein vorläufiger Wert, der später durch den endgültigen
     * ersetzt wurde, ist etwas anderes als einer, der von Anfang an so dastand.
     */
    public function replaceWith(float $mean, float $minimum, float $maximum, string $source, \DateTimeImmutable $moment): void
    {
        $this->mean = $mean;
        $this->minimum = $minimum;
        $this->maximum = $maximum;
        $this->source = $source;
        $this->fetchedAt = $moment;
        $this->replacedAt = $moment;
    }
}
