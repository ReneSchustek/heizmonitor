<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\AnomalyKind;
use App\Enum\AnomalyState;
use App\Enum\FindingSeverity;
use App\Repository\AnomalyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine erkannte Auffälligkeit.
 *
 * Sie beschreibt eine Beobachtung, keine Ursache. „Bad wurde am 14.01. von 08:12 bis
 * 12:40 durchgehend beheizt (4 h 28 min, Schwelle 4 h)" ist eine Beobachtung. Warum, weiß
 * die Anwendung nicht — und behauptet es nicht.
 *
 * Eine fortdauernde Auffälligkeit ist ein Datensatz, der fortgeschrieben wird. Ein
 * Eintrag je Prüflauf ergäbe bei einem seit drei Tagen nicht erreichbaren Gerät
 * über achthundert Zeilen, und niemand liest die achthundertste.
 *
 * Die Datengrundlage steht dabei. Eine Auffälligkeit aus lückenhaften Daten ist
 * schwächer und muss das sagen; ohne diese Angabe wiegt ein halber Tag so viel wie ein
 * ganzer.
 */
#[ORM\Entity(repositoryClass: AnomalyRepository::class)]
#[ORM\Table(name: 'app_anomaly')]
#[ORM\Index(name: 'idx_anomaly_open', columns: ['property_id', 'state', 'severity'])]
#[ORM\Index(name: 'idx_anomaly_subject', columns: ['kind', 'room_id', 'device_id'])]
#[Auditable(subjectType: 'anomaly')]
class Anomaly
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    #[ORM\Column(length: 40, enumType: AnomalyKind::class)]
    private AnomalyKind $kind;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Room $room = null;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?SmartHomeDevice $device = null;

    #[ORM\Column(length: 20, enumType: FindingSeverity::class)]
    private FindingSeverity $severity;

    #[ORM\Column(length: 20, enumType: AnomalyState::class)]
    private AnomalyState $state = AnomalyState::Open;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    /** Wann sie zuletzt noch bestand — bei einer fortdauernden wächst dieser Wert. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $lastSeenAt;

    /** Wann sie aufhörte. Leer heißt: Sie besteht noch. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endedAt = null;

    /**
     * Die Zahlen des Beobachtungstexts — Messwert, Schwelle, Dauer.
     *
     * @var array<string, string|float>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $observation = [];

    /**
     * Die Formulierung, wenn die Art mehr als eine hat. Leer heißt: die übliche.
     *
     * Ein gemeldetes offenes Fenster und ein bloß gemessener Temperaturabfall sind
     * derselbe Vorgang aus zwei Blickwinkeln — aber nicht derselbe Satz.
     */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $variant = null;

    /** Der Anteil vorhandener Daten im betrachteten Zeitraum, in Prozent. */
    #[ORM\Column(type: Types::FLOAT)]
    private float $coverage = 100.0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $handledAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $handledBy = null;

    /**
     * @param array<string, string|float> $observation
     */
    public function __construct(
        Property $property,
        AnomalyKind $kind,
        FindingSeverity $severity,
        \DateTimeImmutable $startedAt,
        array $observation,
        float $coverage = 100.0,
    ) {
        $this->property = $property;
        $this->kind = $kind;
        $this->severity = $severity;
        $this->startedAt = $startedAt;
        $this->lastSeenAt = $startedAt;
        $this->observation = $observation;
        $this->coverage = $coverage;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getKind(): AnomalyKind
    {
        return $this->kind;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function setRoom(?Room $room): void
    {
        $this->room = $room;
    }

    public function getDevice(): ?SmartHomeDevice
    {
        return $this->device;
    }

    public function setDevice(?SmartHomeDevice $device): void
    {
        $this->device = $device;
    }

    public function getSeverity(): FindingSeverity
    {
        return $this->severity;
    }

    public function getState(): AnomalyState
    {
        return $this->state;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getLastSeenAt(): \DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    /**
     * @return array<string, string|float>
     */
    public function getObservation(): array
    {
        return $this->observation;
    }

    public function getCoverage(): float
    {
        return $this->coverage;
    }

    public function getVariant(): ?string
    {
        return $this->variant;
    }

    /**
     * Der Übersetzungsschlüssel des Beobachtungstexts — mit Fassung, wo es eine gibt.
     */
    public function observationText(): string
    {
        return $this->kind->observation().(null === $this->variant ? '' : '.'.$this->variant);
    }

    /**
     * Ob die Datengrundlage lückenhaft war — dann wiegt der Befund weniger.
     */
    public function isThin(): bool
    {
        return $this->coverage < 100.0;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getHandledAt(): ?\DateTimeImmutable
    {
        return $this->handledAt;
    }

    public function getHandledBy(): ?User
    {
        return $this->handledBy;
    }

    public function isOpen(): bool
    {
        return $this->state->isOpen();
    }

    public function stillRuns(): bool
    {
        return null === $this->endedAt;
    }

    /**
     * Schreibt eine fortdauernde Auffälligkeit fort.
     *
     * Ein Datensatz und keiner je Lauf. Die Zahlen wachsen mit — die Dauer, der Messwert;
     * der Beginn bleibt, wo er war.
     *
     * @param array<string, string|float> $observation
     */
    public function continue(\DateTimeImmutable $moment, array $observation, float $coverage, ?string $variant = null): void
    {
        $this->lastSeenAt = $moment;
        $this->observation = $observation;
        $this->coverage = $coverage;
        // Die Fassung wandert mit: Kommt ein Fensterkontakt hinzu, heißt der Satz ab dann
        // anders — und er soll den Stand von jetzt beschreiben, nicht den von damals.
        $this->variant = $variant;
        $this->endedAt = null;
    }

    /**
     * Beendet eine Auffälligkeit, weil sie nicht mehr besteht.
     *
     * Sie verschwindet nicht. Was einmal auffiel, bleibt nachlesbar; ein Hinweis, der
     * sich von selbst aus der Liste nimmt, war hinterher nie da.
     */
    public function end(\DateTimeImmutable $moment): void
    {
        $this->endedAt ??= $moment;
    }

    public function acknowledge(\DateTimeImmutable $moment, ?User $user, ?string $note): void
    {
        $this->changeState(AnomalyState::Acknowledged, $moment, $user, $note);
    }

    public function resolve(\DateTimeImmutable $moment, ?User $user, ?string $note): void
    {
        $this->changeState(AnomalyState::Resolved, $moment, $user, $note);
    }

    /**
     * Verwirft die Auffälligkeit — sie war für diesen Fall keine.
     */
    public function dismiss(\DateTimeImmutable $moment, ?User $user, ?string $note): void
    {
        $this->changeState(AnomalyState::Dismissed, $moment, $user, $note);
    }

    private function changeState(AnomalyState $state, \DateTimeImmutable $moment, ?User $user, ?string $note): void
    {
        $this->state = $state;
        $this->handledAt = $moment;
        $this->handledBy = $user;
        $this->note = null === $note || '' === trim($note) ? null : trim($note);
    }
}
