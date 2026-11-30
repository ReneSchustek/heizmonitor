<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\NotificationChannelKind;
use App\Repository\NotificationChannelRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein eingerichteter Versandweg.
 *
 * Das Geheimnis liegt verschlüsselt und verlässt die Entität nur über einen Dienst. Es
 * steht in keiner Protokollzeile und in keiner Formularanzeige; wer es ändern will, trägt
 * ein neues ein.
 *
 * Wann er zuletzt getragen hat, steht daran. Ein Weg, der seit drei Wochen scheitert,
 * fällt sonst niemandem auf: Eine Benachrichtigung, die nicht ankommt, meldet sich nicht.
 */
#[ORM\Entity(repositoryClass: NotificationChannelRepository::class)]
#[ORM\Table(name: 'app_notification_channel')]
#[Auditable(
    subjectType: 'notification_channel',
    hidden: ['encryptedSecret'],
    ignored: ['lastSuccessAt', 'lastFailureAt', 'lastError'],
)]
class NotificationChannel
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(length: 20, enumType: NotificationChannelKind::class)]
    private NotificationChannelKind $kind;

    /** Der Server, den dieser Weg anspricht. Bei E-Mail leer. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $endpoint = null;

    /** Wohin — Adresse, Thema oder leer, je nach Weg. */
    #[ORM\Column(length: 255)]
    private string $recipient = '';

    /**
     * Die Sprache der Nachrichten dieses Wegs. Leer heißt: die Vorgabe der Anwendung.
     *
     * Sie hängt am Weg und nicht am Konto: Ein Empfänger ist eine Adresse oder ein Thema
     * und muss kein Konto dieser Anwendung sein.
     */
    #[ORM\Column(length: 5, nullable: true)]
    private ?string $locale = null;

    /** Verschlüsselt. Im Klartext gibt es ihn nur im Augenblick des Versands. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $encryptedSecret = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastSuccessAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastFailureAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastError = null;

    /**
     * Das eingetragene Geheimnis, solange es noch nicht verschlüsselt ist.
     *
     * Nicht abgebildet: Es geht durch das Formular und weiter zum Verschlüsseler, nie in
     * die Datenbank.
     */
    private ?string $secret = null;

    public function __construct(Property $property, string $name, NotificationChannelKind $kind)
    {
        $this->property = $property;
        $this->name = $name;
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

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getKind(): NotificationChannelKind
    {
        return $this->kind;
    }

    public function getEndpoint(): ?string
    {
        return $this->endpoint;
    }

    public function setEndpoint(?string $endpoint): void
    {
        $this->endpoint = $endpoint;
    }

    public function getRecipient(): string
    {
        return $this->recipient;
    }

    public function setRecipient(string $recipient): void
    {
        $this->recipient = $recipient;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): void
    {
        $this->locale = '' === $locale ? null : $locale;
    }

    public function getEncryptedSecret(): ?string
    {
        return $this->encryptedSecret;
    }

    public function setEncryptedSecret(?string $ciphertext): void
    {
        $this->encryptedSecret = $ciphertext;
    }

    public function getSecret(): ?string
    {
        return $this->secret;
    }

    public function setSecret(?string $secret): void
    {
        $this->secret = null === $secret || '' === trim($secret) ? null : $secret;
    }

    /**
     * Ob überhaupt ein Geheimnis hinterlegt ist — ohne es zu nennen.
     */
    public function hasSecret(): bool
    {
        return null !== $this->encryptedSecret;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getLastSuccessAt(): ?\DateTimeImmutable
    {
        return $this->lastSuccessAt;
    }

    public function getLastFailureAt(): ?\DateTimeImmutable
    {
        return $this->lastFailureAt;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function succeeded(\DateTimeImmutable $moment): void
    {
        $this->lastSuccessAt = $moment;
        $this->lastError = null;
    }

    /**
     * Hält den letzten Fehlschlag fest — mit dem Grund, aber ohne Zugangsdaten.
     */
    public function failed(\DateTimeImmutable $moment, string $reason): void
    {
        $this->lastFailureAt = $moment;
        // Auf die Länge der Fehler-Spalte gekürzt.
        $this->lastError = mb_substr($reason, 0, 255);
    }

    /**
     * Ob dieser Weg zuletzt gescheitert ist, ohne seither wieder getragen zu haben.
     */
    public function isTroubled(): bool
    {
        if (!$this->lastFailureAt instanceof \DateTimeImmutable) {
            return false;
        }

        return !$this->lastSuccessAt instanceof \DateTimeImmutable
            || $this->lastSuccessAt < $this->lastFailureAt;
    }
}
