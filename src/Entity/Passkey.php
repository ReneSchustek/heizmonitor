<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PasskeyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein hinterlegter Passkey.
 *
 * Der eigentliche Datensatz der Bibliothek steht als Ganzes in `record` — er enthält den
 * öffentlichen Schlüssel, den Vertrauenspfad und den Zähler und ändert seinen Aufbau mit
 * jeder Fassung des Standards. Ihn Spalte für Spalte nachzubilden hieße, diese Änderungen
 * mitzupflegen, ohne je darauf abzufragen.
 *
 * Eigene Spalten bekommt nur, wonach die Anwendung tatsächlich sucht oder was sie anzeigt:
 * die Kennung des Schlüssels, sein Konto, sein Name und die beiden Zeitpunkte.
 */
#[ORM\Entity(repositoryClass: PasskeyRepository::class)]
#[ORM\Table(name: 'app_passkey')]
#[ORM\UniqueConstraint(name: 'uniq_app_passkey_credential', columns: ['credential_id'])]
class Passkey
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /**
     * Die Kennung des Schlüssels, base64-kodiert. Sie kommt roh vom Gerät; der Standard lässt
     * bis zu 1023 Byte zu, base64 macht daraus 1364 Zeichen.
     */
    #[ORM\Column(length: 1364)]
    private string $credentialId;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(type: Types::TEXT)]
    private string $record;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        User $user,
        string $credentialId,
        string $name,
        string $record,
        \DateTimeImmutable $createdAt,
    ) {
        $this->user = $user;
        $this->credentialId = $credentialId;
        $this->name = $name;
        $this->record = $record;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCredentialId(): string
    {
        return $this->credentialId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getRecord(): string
    {
        return $this->record;
    }

    /**
     * Wird nach jeder Anmeldung neu geschrieben: Im Datensatz steht der Zähler des
     * Schlüssels, und der wächst mit jeder Verwendung. Bliebe er stehen, hielte die
     * Prüfung die nächste Anmeldung für einen Wiedereinspielversuch.
     */
    public function refresh(string $record, \DateTimeImmutable $usedAt): void
    {
        $this->record = $record;
        $this->lastUsedAt = $usedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }
}
