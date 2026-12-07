<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\NotificationState;
use App\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Nachricht auf ihrem Weg nach draußen.
 *
 * Sie steht in der Datenbank, bevor sie hinausgeht. Ein Versand, der nur im Arbeitsspeicher
 * geplant ist, verschwindet mit dem Neustart — und niemand erfährt, dass er ausblieb.
 *
 * Der früheste Versandzeitpunkt trägt die Ruhezeit. Außerhalb des Sendefensters wird
 * nicht verworfen, sondern zurückgestellt: Eine verlorene Nachricht ist schlimmer als eine
 * späte.
 *
 * Der Abdruck macht den Versand wiederholbar ohne Dublette. Dieselbe Meldung derselben
 * Regel über denselben Weg entsteht nur einmal je Sperrfrist.
 *
 * Kein Geheimnis, keine Koordinate, kein interner Pfad steht im Text. Er geht aus dem
 * Haus.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'app_notification')]
#[ORM\Index(name: 'idx_notification_due', columns: ['state', 'earliest_at'])]
#[ORM\Index(name: 'idx_notification_digest', columns: ['rule_id', 'channel_id', 'state'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    /** Die Regel, aus der sie entstand. Leer heißt: von Hand ausgelöst. */
    #[ORM\ManyToOne(targetEntity: NotificationRule::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?NotificationRule $rule = null;

    #[ORM\ManyToOne(targetEntity: NotificationChannel::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private NotificationChannel $channel;

    #[ORM\Column(length: 200)]
    private string $subject;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    /** Die Abdrücke der eingesammelten Anlässe — sonst käme jeder beim nächsten Lauf erneut. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $absorbed = null;

    /** Der Abdruck des Anlasses — er hält die Sperrfrist. */
    #[ORM\Column(length: 64)]
    private string $fingerprint;

    #[ORM\Column(length: 20, enumType: NotificationState::class)]
    private NotificationState $state = NotificationState::Pending;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** Vor diesem Zeitpunkt geht sie nicht hinaus. Die Ruhezeit schiebt ihn. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $earliestAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastError = null;

    /** Wie viele Befunde in ihr zusammengefasst sind — mindestens einer. */
    #[ORM\Column]
    private int $findings = 1;

    public function __construct(
        Property $property,
        NotificationChannel $channel,
        string $subject,
        string $body,
        string $fingerprint,
        \DateTimeImmutable $createdAt,
        ?\DateTimeImmutable $earliestAt = null,
    ) {
        $this->property = $property;
        $this->channel = $channel;
        $this->subject = $subject;
        $this->body = $body;
        $this->fingerprint = $fingerprint;
        $this->createdAt = $createdAt;
        $this->earliestAt = $earliestAt ?? $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getRule(): ?NotificationRule
    {
        return $this->rule;
    }

    public function setRule(?NotificationRule $rule): void
    {
        $this->rule = $rule;
    }

    public function getChannel(): NotificationChannel
    {
        return $this->channel;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function getState(): NotificationState
    {
        return $this->state;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEarliestAt(): \DateTimeImmutable
    {
        return $this->earliestAt;
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getFindings(): int
    {
        return $this->findings;
    }

    /**
     * Nimmt einen weiteren Befund in dieselbe Nachricht auf.
     *
     * Mehrere Befunde in einem Zeitfenster gehen als eine Nachricht hinaus; fünf
     * einzelne Nachrichten in fünf Minuten liest niemand fünfmal.
     */
    public function carries(string $fingerprint): bool
    {
        return $this->fingerprint === $fingerprint || str_contains((string) $this->absorbed, $fingerprint);
    }

    public function absorb(string $subject, string $body, string $fingerprint): void
    {
        // Auf die Länge der Betreff-Spalte gekürzt.
        $this->subject = mb_substr($subject, 0, 200);
        $this->body = $body;
        $this->absorbed .= $fingerprint.' ';
        ++$this->findings;
    }

    /**
     * Verschiebt den frühesten Versand — die Ruhezeit tut das, nicht der Versand selbst.
     */
    public function deferTo(\DateTimeImmutable $moment): void
    {
        $this->earliestAt = $moment;
    }

    public function isDue(\DateTimeImmutable $moment): bool
    {
        return $this->state->isOpen() && $this->earliestAt <= $moment;
    }

    public function sending(): void
    {
        $this->state = NotificationState::Sending;
        ++$this->attempts;
    }

    public function sent(\DateTimeImmutable $moment): void
    {
        $this->state = NotificationState::Sent;
        $this->sentAt = $moment;
        $this->lastError = null;
    }

    /**
     * Hält einen Fehlschlag fest.
     *
     * @param bool $again ob ein weiterer Versuch folgen soll
     */
    public function failed(string $reason, bool $again, ?\DateTimeImmutable $next = null): void
    {
        // Auf die Länge der Fehler-Spalte gekürzt.
        $this->lastError = mb_substr($reason, 0, 255);
        $this->state = $again ? NotificationState::Pending : NotificationState::Failed;

        if ($again && $next instanceof \DateTimeImmutable) {
            $this->earliestAt = $next;
        }
    }

    /**
     * Stellt eine gescheiterte Nachricht wieder in die Schlange.
     *
     * Endgültig gescheitert heißt nicht verloren: Wer den Server repariert hat, will sie
     * hinausschicken und nicht neu schreiben.
     */
    public function retry(\DateTimeImmutable $moment): void
    {
        $this->state = NotificationState::Pending;
        $this->earliestAt = $moment;
        $this->lastError = null;
    }
}
