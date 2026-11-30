<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Repository\PropertyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Objekt — das Haus, die Wohnung, die Ferienwohnung.
 *
 * Es ist die oberste Ebene und trägt Zeitzone und Währung selbst. Beide schlagen die
 * globale Einstellung: Eine Ferienwohnung in einem anderen Land rechnet in einer anderen
 * Währung ab, und ihre Messwerte gehören in ihre Zeitzone, nicht in die des Betreibers.
 *
 * Gelöscht wird nicht, sobald Daten daran hängen. Ein Objekt wird deaktiviert: Es
 * verschwindet aus der Gegenwart und bleibt in jeder Auswertung der Vergangenheit stehen.
 */
#[ORM\Entity(repositoryClass: PropertyRepository::class)]
#[ORM\Table(name: 'app_property')]
#[Auditable(subjectType: 'property')]
class Property
{
    /** Der Wert der Aufbewahrungsfrist, der für „gar nicht löschen" steht. */
    public const string RETENTION_UNLIMITED = 'unlimited';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $address = null;

    /**
     * Zeitzone und Währung stehen hier und nicht nur global: Sie gehören zum Ort, nicht
     * zur Installation.
     */
    #[ORM\Column(length: 64)]
    private string $timezone;

    #[ORM\Column(length: 3)]
    private string $currency;

    /**
     * Wie lange die Rohdaten dieses Objekts aufbewahrt werden, als Dauer nach ISO 8601.
     * `null` heißt: es gilt die Einstellung der Anwendung; `unlimited` heißt: unbegrenzt.
     *
     * Die Frist gilt nur für Messwerte. Tages- und Monatswerte bleiben; ohne diese
     * Trennung wäre eine Frist der Verzicht auf jeden Jahresvergleich.
     */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $retention = null;

    /**
     * Der Ort für die Wetterdaten: Breite und Länge in Grad.
     *
     * Von Hand eingetragen und nie von selbst ermittelt. Der Standort einer Wohnung ist
     * ein persönliches Datum; ihn aus einer Anschrift oder einer Netzadresse abzuleiten
     * hieße, ihn ohne Zutun zu erheben.
     *
     * Ohne ihn gibt es keine Wetterdaten — und keine erfundene Ersatztemperatur.
     *
     * @var ?numeric-string
     */
    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6, nullable: true)]
    private ?string $latitude = null;

    /** @var ?numeric-string */
    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6, nullable: true)]
    private ?string $longitude = null;

    #[ORM\Column]
    private bool $active = true;

    /**
     * Ob dieses Objekt zum Demo-Bestand gehört.
     *
     * Die Marke hängt am Objekt und nicht an einer Einstellung. Eine Installation kann
     * beides enthalten — einen erfundenen Bestand zum Ansehen und einen echten daneben;
     * ohne die Marke am Objekt ließe sich das eine nicht vom anderen entfernen.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $demo = false;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $name,
        string $timezone,
        string $currency,
        \DateTimeImmutable $createdAt,
    ) {
        $this->name = $name;
        $this->timezone = $timezone;
        $this->currency = $currency;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRetention(): ?string
    {
        return $this->retention;
    }

    public function setRetention(?string $retention): void
    {
        $this->retention = $retention;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): void
    {
        $this->address = $address;
    }

    /**
     * @return ?numeric-string
     */
    public function getLatitude(): ?string
    {
        return $this->latitude;
    }

    /**
     * @param ?numeric-string $latitude
     */
    public function setLatitude(?string $latitude): void
    {
        $this->latitude = $latitude;
    }

    /**
     * @return ?numeric-string
     */
    public function getLongitude(): ?string
    {
        return $this->longitude;
    }

    /**
     * @param ?numeric-string $longitude
     */
    public function setLongitude(?string $longitude): void
    {
        $this->longitude = $longitude;
    }

    /**
     * Ob für dieses Objekt Wetterdaten abgerufen werden können.
     */
    public function hasLocation(): bool
    {
        return null !== $this->latitude && null !== $this->longitude;
    }

    /**
     * Der Ort, wie ihn die Anbindung versteht.
     *
     * Er wird nirgends protokolliert. Die Koordinaten einer Wohnung sind eine Anschrift.
     */
    public function location(): ?string
    {
        return $this->hasLocation() ? $this->latitude.','.$this->longitude : null;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): void
    {
        $this->timezone = $timezone;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): void
    {
        $this->currency = $currency;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function isDemo(): bool
    {
        return $this->demo;
    }

    public function markAsDemo(): void
    {
        $this->demo = true;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
