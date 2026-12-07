<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\Capability;
use App\Enum\DeviceState;
use App\Enum\DeviceType;
use App\Enum\TemperatureSource;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\TemperatureRange;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein übernommenes Gerät hinter einer Verbindung.
 *
 * Die Kennung der Anlage ist nur je Verbindung eindeutig. Zwei Anlagen dürfen dieselbe
 * Kennung führen — sie vergeben sie unabhängig voneinander, und eine global eindeutige
 * Annahme führte dazu, dass die zweite Anlage ihr Gerät nicht übernehmen könnte.
 *
 * Ein Gerät wird nie gelöscht, solange Messwerte an ihm hängen. Es wird abgeschaltet.
 * Ein gelöschtes machte jede Auswertung unlesbar, die es enthält.
 */
#[ORM\Entity(repositoryClass: SmartHomeDeviceRepository::class)]
#[ORM\Table(name: 'app_smart_home_device')]
#[ORM\UniqueConstraint(name: 'uniq_app_device_external', columns: ['connection_id', 'external_id'])]
#[Auditable(
    subjectType: 'device',
    ignored: ['battery', 'lastContactAt', 'state', 'firmware'],
)]
class SmartHomeDevice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SmartHomeConnection::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SmartHomeConnection $connection;

    /** Wie die Anlage das Gerät nennt — ihre Kennung, nicht unsere. */
    #[ORM\Column(length: 120)]
    private string $externalId;

    /** Der angezeigte Name. Er darf vom Namen der Anlage abweichen. */
    #[ORM\Column(length: 120)]
    private string $name;

    /**
     * Der Name, den die Anlage zuletzt gemeldet hat. Er steht daneben, damit der Abgleich
     * eine Umbenennung erkennt, ohne den angezeigten Namen anzufassen.
     */
    #[ORM\Column(length: 120)]
    private string $providerName;

    /**
     * Ob der Name hier vergeben wurde. Dann hat er Vorrang: Wer sein Gerät „Bad oben"
     * genannt hat, will es nach dem nächsten Abgleich nicht wieder „Regler 3" heißen sehen.
     */
    #[ORM\Column]
    private bool $nameOverridden = false;

    #[ORM\Column(length: 20, enumType: DeviceType::class)]
    private DeviceType $type = DeviceType::Other;

    #[ORM\Column(length: 120)]
    private string $manufacturer = '';

    #[ORM\Column(length: 120)]
    private string $model = '';

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $firmware = null;

    #[ORM\Column(length: 20, enumType: DeviceState::class)]
    private DeviceState $state = DeviceState::Unknown;

    /** Prozent, wie die Anlage sie meldet. `null` heißt: nicht gemeldet, nicht geraten. */
    #[ORM\Column(nullable: true)]
    private ?int $battery = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastContactAt = null;

    /**
     * Der Bereich, in dem sich die Solltemperatur verstellen lässt — so, wie das Gerät ihn
     * meldet. Drei einzelne Spalten und kein eingebettetes Objekt: Ein Gerät ohne
     * Verstellbereich hat keinen, und ein eingebettetes Objekt aus drei leeren Werten wäre
     * schwerer zu lesen als drei leere Spalten.
     */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $targetMinimum = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $targetMaximum = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $targetStep = null;

    #[ORM\Column]
    private bool $active = true;

    /** Leer heißt: wie die Geräteart. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true, enumType: TemperatureSource::class)]
    private ?TemperatureSource $temperatureSource = null;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Room $room = null;

    /**
     * Was das Gerät sonst noch meldet und die Anwendung nicht bedient. Es steht hier, damit
     * sichtbar bleibt, dass das Gerät mehr kann — verworfen wüsste es niemand.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $unknownCapabilities = [];

    /** @var Collection<int, DeviceCapability> */
    #[ORM\OneToMany(targetEntity: DeviceCapability::class, mappedBy: 'device', cascade: ['persist'], orphanRemoval: true)]
    private Collection $capabilities;

    public function __construct(SmartHomeConnection $connection, string $externalId, string $name)
    {
        $this->connection = $connection;
        $this->externalId = $externalId;
        $this->name = $name;
        $this->providerName = $name;
        $this->capabilities = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConnection(): SmartHomeConnection
    {
        return $this->connection;
    }

    public function getExternalId(): string
    {
        return $this->externalId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Ein hier vergebener Name überlebt jeden weiteren Abgleich.
     */
    public function rename(string $name): void
    {
        $this->name = $name;
        $this->nameOverridden = true;
    }

    public function getProviderName(): string
    {
        return $this->providerName;
    }

    public function isNameOverridden(): bool
    {
        return $this->nameOverridden;
    }

    /**
     * Übernimmt den Namen der Anlage — ausdrücklich und nicht nebenbei.
     */
    public function acceptProviderName(): void
    {
        $this->name = $this->providerName;
        $this->nameOverridden = false;
    }

    /**
     * Hält fest, wie die Anlage das Gerät aktuell nennt. Der angezeigte Name bleibt, wie er
     * ist: Ob er nachgezogen wird, entscheidet der Benutzer.
     */
    public function noteProviderName(string $name): void
    {
        $this->providerName = $name;
    }

    public function getType(): DeviceType
    {
        return $this->type;
    }

    /**
     * Wie das Gerät für die Raumtemperatur zählt: die Wahl, sonst die Vorgabe der Geräteart.
     */
    public function getTemperatureSource(): TemperatureSource
    {
        return $this->temperatureSource ?? TemperatureSource::defaultFor($this->type);
    }

    /**
     * Was jemand gewählt hat; `null` heißt, es gilt die Geräteart.
     */
    public function getChosenTemperatureSource(): ?TemperatureSource
    {
        return $this->temperatureSource;
    }

    public function setChosenTemperatureSource(?TemperatureSource $source): void
    {
        $this->temperatureSource = $source;
    }

    public function setType(DeviceType $type): void
    {
        $this->type = $type;
    }

    public function getManufacturer(): string
    {
        return $this->manufacturer;
    }

    public function setManufacturer(string $manufacturer): void
    {
        $this->manufacturer = $manufacturer;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function setModel(string $model): void
    {
        $this->model = $model;
    }

    public function getFirmware(): ?string
    {
        return $this->firmware;
    }

    public function setFirmware(?string $firmware): void
    {
        $this->firmware = $firmware;
    }

    public function getState(): DeviceState
    {
        return $this->state;
    }

    public function reportedAt(\DateTimeImmutable $moment): void
    {
        $this->state = DeviceState::Present;
        $this->lastContactAt = $moment;
    }

    public function notReported(): void
    {
        $this->state = DeviceState::Missing;
    }

    public function getBattery(): ?int
    {
        return $this->battery;
    }

    public function setBattery(?int $battery): void
    {
        $this->battery = $battery;
    }

    public function getLastContactAt(): ?\DateTimeImmutable
    {
        return $this->lastContactAt;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    /**
     * Das Objekt, zu dem dieses Gerät gehört — über seine Verbindung.
     *
     * Sie steht hier, damit niemand `getConnection()->getProperty()` schreiben muss: Eine
     * Kette über zwei fremde Objekte bindet den Aufrufer an einen Aufbau, der ihn nichts
     * angeht.
     */
    public function getProperty(): Property
    {
        return $this->connection->getProperty();
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function setRoom(?Room $room): void
    {
        $this->room = $room;
    }

    /**
     * In welchem Bereich sich die Solltemperatur verstellen lässt. `null` heißt: Das Gerät
     * hat nichts dazu gemeldet — dann wird auch nichts gesetzt.
     */
    public function getTargetRange(): ?TemperatureRange
    {
        return null === $this->targetMinimum || null === $this->targetMaximum || null === $this->targetStep
            ? null
            : new TemperatureRange((float) $this->targetMinimum, (float) $this->targetMaximum, (float) $this->targetStep);
    }

    public function setTargetRange(?TemperatureRange $range): void
    {
        $this->targetMinimum = null === $range ? null : \sprintf('%.2F', $range->minimum);
        $this->targetMaximum = null === $range ? null : \sprintf('%.2F', $range->maximum);
        $this->targetStep = null === $range ? null : \sprintf('%.2F', $range->step);
    }

    /**
     * @return list<string>
     */
    public function getUnknownCapabilities(): array
    {
        return $this->unknownCapabilities;
    }

    /**
     * @param list<string> $unknown
     */
    public function setUnknownCapabilities(array $unknown): void
    {
        $this->unknownCapabilities = $unknown;
    }

    /**
     * Was das Gerät kann, als Aufzählung.
     *
     * Nach außen gibt es die Sammlung der Zeilen nicht: Wer sie in der Hand hat, kann an
     * den Methoden dieser Klasse vorbei eine Fähigkeit eintragen, die kein Gerät gemeldet
     * hat.
     *
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        return array_values(array_map(
            static fn (DeviceCapability $capability): Capability => $capability->getCapability(),
            $this->capabilities->toArray(),
        ));
    }

    /**
     * Ob an dieses Gerät dieser Zielwert gehen darf: eingeschaltet, vorhanden, schreibfähig
     * und im Regelbereich. Ein Wert außerhalb wird abgewiesen und nicht gerundet.
     */
    public function acceptsTarget(float $celsius): bool
    {
        return $this->active
            && DeviceState::Missing !== $this->state
            && $this->can(Capability::TemperatureWrite)
            && true === $this->getTargetRange()?->accepts($celsius);
    }

    public function can(Capability $capability): bool
    {
        return \in_array($capability, $this->capabilities(), true);
    }

    public function addCapability(Capability $capability): void
    {
        if ($this->can($capability)) {
            return;
        }

        $this->capabilities->add(new DeviceCapability($this, $capability));
    }

    public function removeCapability(Capability $capability): void
    {
        foreach ($this->capabilities as $entry) {
            if ($entry->getCapability() === $capability) {
                $this->capabilities->removeElement($entry);
            }
        }
    }
}
