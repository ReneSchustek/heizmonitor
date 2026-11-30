<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\ConnectionState;
use App\Repository\SmartHomeConnectionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Der Zugang zu einem Smart-Home-System eines Objekts.
 *
 * Mehrere je Objekt sind der Normalfall. Ein Haus mit zwei Boxen ist keine Ausnahme,
 * und eine Anwendung, die nur eine kennt, zwingt zu einer zweiten Installation.
 *
 * Das Kennwort liegt verschlüsselt. Wie beim zweiten Faktor steht in der Spalte der
 * Geheimtext und im Arbeitsspeicher der Klartext; entschlüsselt wird beim Laden, sonst
 * nirgends.
 */
#[ORM\Entity(repositoryClass: SmartHomeConnectionRepository::class)]
#[ORM\Table(name: 'app_smart_home_connection')]
#[Auditable(
    subjectType: 'connection',
    hidden: ['encryptedPassword'],
    ignored: ['lastSuccessAt', 'lastError', 'consecutiveFailures', 'state'],
)]
class SmartHomeConnection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Property $property;

    #[ORM\Column(length: 120)]
    private string $name;

    /** Welcher Anbieter zuständig ist — die Anwendung nennt hier keinen Herstellernamen. */
    #[ORM\Column(length: 40)]
    private string $providerKind;

    #[ORM\Column(length: 255)]
    private string $address;

    #[ORM\Column(length: 120)]
    private string $username = '';

    #[ORM\Column(name: 'password', type: Types::TEXT, nullable: true)]
    private ?string $encryptedPassword = null;

    private ?string $password = null;

    /**
     * Wie oft abgefragt wird, als Dauer nach ISO 8601. `null` heißt: so oft, wie es die
     * Einstellung sagt — die Verbindung erfindet keine eigene Vorgabe.
     */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $pollInterval = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(length: 20, enumType: ConnectionState::class)]
    private ConnectionState $state = ConnectionState::Untested;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastSuccessAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column]
    private int $consecutiveFailures = 0;

    /**
     * Wann die nächste Abfrage fällig ist. `null` heißt: sofort — eine frisch angelegte
     * Verbindung wartet nicht erst ein Intervall ab.
     */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $nextPollAt = null;

    public function __construct(Property $property, string $name, string $providerKind, string $address)
    {
        $this->property = $property;
        $this->name = $name;
        $this->providerKind = $providerKind;
        $this->address = $address;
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

    public function getProviderKind(): string
    {
        return $this->providerKind;
    }

    public function setProviderKind(string $providerKind): void
    {
        $this->providerKind = $providerKind;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function setAddress(string $address): void
    {
        $this->address = $address;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): void
    {
        $this->username = $username;
    }

    /** Der Klartext — nur im Arbeitsspeicher, gesetzt beim Laden oder beim Eintragen. */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): void
    {
        $this->password = $password;
    }

    public function getEncryptedPassword(): ?string
    {
        return $this->encryptedPassword;
    }

    public function setEncryptedPassword(?string $ciphertext): void
    {
        $this->encryptedPassword = $ciphertext;
    }

    public function getPollInterval(): ?string
    {
        return $this->pollInterval;
    }

    public function setPollInterval(?string $pollInterval): void
    {
        $this->pollInterval = $pollInterval;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getState(): ConnectionState
    {
        return $this->state;
    }

    public function getLastSuccessAt(): ?\DateTimeImmutable
    {
        return $this->lastSuccessAt;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getConsecutiveFailures(): int
    {
        return $this->consecutiveFailures;
    }

    /**
     * Ein geglückter Zugriff setzt den Zähler zurück. Eine Verbindung, die einmal am Tag
     * wackelt und sonst läuft, soll nicht irgendwann als kaputt gelten.
     */
    public function succeeded(\DateTimeImmutable $moment): void
    {
        $this->state = ConnectionState::Ok;
        $this->lastSuccessAt = $moment;
        $this->lastError = null;
        $this->consecutiveFailures = 0;
    }

    /**
     * Ein Fehlschlag zählt. Ab der eingestellten Grenze steht die Verbindung auf `Error`
     * und wird nicht weiter abgefragt.
     *
     * Die Meldung enthält keine Zugangsdaten — sie steht in der Oberfläche und im Protokoll.
     */
    public function failed(string $message, int $limit): void
    {
        ++$this->consecutiveFailures;
        $this->lastError = $message;

        if ($this->consecutiveFailures >= $limit) {
            $this->state = ConnectionState::Error;
        }
    }

    /**
     * Setzt den Fehlerzustand zurück, ohne einen Erfolg zu behaupten. Gedacht für den
     * Augenblick, in dem jemand die Verbindung nach einem Fehler wieder freigibt.
     */
    public function reset(): void
    {
        $this->state = ConnectionState::Untested;
        $this->consecutiveFailures = 0;
        $this->lastError = null;
    }

    /**
     * Ob sie abgefragt werden soll. `Error` bremst — bis jemand hinsieht.
     */
    public function shouldBePolled(): bool
    {
        return $this->active && ConnectionState::Error !== $this->state;
    }

    public function getNextPollAt(): ?\DateTimeImmutable
    {
        return $this->nextPollAt;
    }

    /**
     * Ob die Abfrage jetzt ansteht.
     */
    public function isDue(\DateTimeImmutable $moment): bool
    {
        return $this->shouldBePolled() && (null === $this->nextPollAt || $this->nextPollAt <= $moment);
    }

    /**
     * Setzt den nächsten Termin — auch nach einem Fehlschlag. Ohne das bliebe eine
     * ausgefallene Verbindung dauerhaft fällig und liefe in eine Endlosschleife von
     * Abfragen, die alle scheitern.
     */
    public function scheduleNextPoll(\DateTimeImmutable $moment, \DateInterval $interval): void
    {
        $this->nextPollAt = $moment->add($interval);
    }

    /**
     * Das Intervall dieser Verbindung, sonst das mitgegebene der Anwendung.
     */
    public function intervalOr(\DateInterval $fallback): \DateInterval
    {
        return null === $this->pollInterval ? $fallback : new \DateInterval($this->pollInterval);
    }
}
