<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\MeterKind;
use App\Enum\ValueOrigin;
use App\Repository\MeterDeviceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Erfassungsgerät des Abrechners — Heizkostenverteiler oder Zähler.
 *
 * Der Zeitraum ist halboffen: `[Einbau, Ausbau)`. Das Ausbaudatum ist der Tag des
 * Ausbaus, und an diesem Tag zählt bereits das Nachfolgegerät. Eine Abrechnung schreibt
 * „01.12.2024–13.05.2025" und „13.05.2025–heute": Der Wechseltag steht an beiden Geräten
 * und wird trotzdem nur einmal gezählt. Wäre der Ausbautag der letzte gezählte, ergäbe
 * jeder Wechsel einen Tag doppelten Verbrauch.
 *
 * Beide Enden dürfen offen sein. Ohne Einbaudatum gilt das Gerät als seit jeher
 * eingebaut, ohne Ausbaudatum als weiterhin in Betrieb. Ein Datum zu erfinden, das auf
 * keiner Abrechnung steht, wäre die schlechtere Auskunft.
 *
 * Der Raum ist zuordenbar, nicht zwingend. Ein Gerät ohne Raum bleibt gültig; es fehlt
 * dann nur in der Gegenüberstellung, und die Anwendung sagt das. Zugeordnet wird nie
 * automatisch: „Bad" und „Badezimmer" sind wahrscheinlich dasselbe, aber wahrscheinlich ist
 * keine Grundlage für eine Verbrauchszuordnung.
 *
 * Die Klasse trägt keinen Herstellernamen des Abrechners. Der erste angebundene Abrechner
 * ist nicht der einzige, und ein Name, der einen von ihnen nennt, stünde nach der zweiten
 * Anbindung in jedem Dienst falsch, der ihn benutzt. Herstellerbegriffe bleiben in
 * `src/Integration/`.
 */
#[ORM\Entity(repositoryClass: MeterDeviceRepository::class)]
#[ORM\Table(name: 'app_meter_device')]
#[ORM\UniqueConstraint(name: 'uniq_meter_device_number', columns: ['unit_id', 'number'])]
#[ORM\Index(name: 'idx_meter_device_room', columns: ['room_id', 'kind'])]
#[Auditable(subjectType: 'meter_device')]
class MeterDevice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Property $property;

    #[ORM\ManyToOne(targetEntity: Unit::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Unit $unit;

    /** Die Gerätenummer, wie sie auf der Abrechnung steht. */
    #[ORM\Column(length: 60)]
    private string $number;

    /** Die Bezeichnung laut Abrechnung — oft der Raumname des Abrechners. */
    #[ORM\Column(length: 160, nullable: true)]
    private ?string $label = null;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Room $room = null;

    #[ORM\Column(length: 30, enumType: MeterKind::class)]
    private MeterKind $kind;

    /** Der erste Tag, an dem dieses Gerät zählt. Leer heißt: seit jeher. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $installedOn = null;

    /** Der Tag des Ausbaus — er zählt nicht mehr mit. Leer heißt: in Betrieb. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $removedOn = null;

    /** Die Leistung des Heizkörpers in Watt, sofern die Abrechnung sie nennt. */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $radiatorOutput = null;

    /** Der Bewertungsfaktor des Abrechners — vier Stellen, weil er so ausgewiesen wird. */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 4, nullable: true)]
    private ?string $ratingFactor = null;

    #[ORM\Column(length: 20, enumType: ValueOrigin::class)]
    private ValueOrigin $origin = ValueOrigin::Manual;

    /**
     * Die Angabe der Abrechnung, aus der dieses Gerät entstanden ist.
     *
     * Wie beim Kostenposten hält der Verweis das Dokument fest (RESTRICT): Verschwände es,
     * bliebe ein Gerät ohne Beleg zurück.
     */
    #[ORM\ManyToOne(targetEntity: BillingDocumentValue::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?BillingDocumentValue $source = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(Unit $unit, string $number, MeterKind $kind)
    {
        $this->unit = $unit;
        $this->property = $unit->getProperty();
        $this->number = $number;
        $this->kind = $kind;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getUnit(): Unit
    {
        return $this->unit;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function setNumber(string $number): void
    {
        $this->number = $number;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): void
    {
        $this->label = $label;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    /**
     * Ordnet das Gerät einem Raum zu — oder hebt die Zuordnung wieder auf.
     */
    public function setRoom(?Room $room): void
    {
        $this->room = $room;
    }

    public function hasRoom(): bool
    {
        return $this->room instanceof Room;
    }

    public function getKind(): MeterKind
    {
        return $this->kind;
    }

    public function setKind(MeterKind $kind): void
    {
        $this->kind = $kind;
    }

    public function getInstalledOn(): ?\DateTimeImmutable
    {
        return $this->installedOn;
    }

    public function setInstalledOn(?\DateTimeImmutable $installedOn): void
    {
        $this->installedOn = $installedOn?->setTime(0, 0);
    }

    public function getRemovedOn(): ?\DateTimeImmutable
    {
        return $this->removedOn;
    }

    public function setRemovedOn(?\DateTimeImmutable $removedOn): void
    {
        $this->removedOn = $removedOn?->setTime(0, 0);
    }

    public function getRadiatorOutput(): ?string
    {
        return $this->radiatorOutput;
    }

    public function setRadiatorOutput(?string $radiatorOutput): void
    {
        $this->radiatorOutput = $radiatorOutput;
    }

    public function getRatingFactor(): ?string
    {
        return $this->ratingFactor;
    }

    public function setRatingFactor(?string $ratingFactor): void
    {
        $this->ratingFactor = $ratingFactor;
    }

    public function getOrigin(): ValueOrigin
    {
        return $this->origin;
    }

    public function setOrigin(ValueOrigin $origin): void
    {
        $this->origin = $origin;
    }

    public function getSource(): ?BillingDocumentValue
    {
        return $this->source;
    }

    /**
     * Bindet das Gerät an die Angabe, aus der es entstanden ist — und übernimmt damit
     * zugleich die Herkunft.
     */
    public function setSource(BillingDocumentValue $source): void
    {
        $this->source = $source;
        $this->origin = ValueOrigin::Imported;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }
}
