<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WebhookDeliveryState;
use App\Enum\WebhookEvent;
use App\Repository\WebhookDeliveryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine einzelne Zustellung an ein Ziel.
 *
 * Der Fehlerkorb ist der Sinn dieser Tabelle. Was nicht ankam, bleibt mit seinem Inhalt
 * stehen und lässt sich erneut verschicken. Eine Zustellung, die nur im Arbeitsspeicher
 * geplant war, verschwindet mit dem Neustart — und niemand erfährt, dass sie ausblieb.
 *
 * Der Inhalt steht daneben und wird nicht neu gebaut. Ein zweiter Versuch soll dasselbe
 * schicken wie der erste; ein neu erzeugter Inhalt beschriebe die Lage von heute und nicht
 * das Ereignis von damals.
 *
 * Sie trägt keine Kennzeichnung fürs Änderungsprotokoll: Sie entsteht aus Läufen und nicht
 * aus Eingaben, und ein Protokoll über maschinell geschriebene Zeilen sagt nichts aus.
 */
#[ORM\Entity(repositoryClass: WebhookDeliveryRepository::class)]
#[ORM\Table(name: 'app_webhook_delivery')]
#[ORM\Index(name: 'idx_webhook_delivery_open', columns: ['state', 'earliest_at'])]
class WebhookDelivery
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Webhook::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Webhook $webhook;

    #[ORM\Column(length: 40, enumType: WebhookEvent::class)]
    private WebhookEvent $event;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $payload;

    #[ORM\Column(length: 20, enumType: WebhookDeliveryState::class)]
    private WebhookDeliveryState $state = WebhookDeliveryState::Pending;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** Frühester nächster Versuch. Ein gestörter Server wird nicht zusätzlich bedrängt. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $earliestAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deliveredAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastError = null;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(Webhook $webhook, WebhookEvent $event, array $payload, \DateTimeImmutable $createdAt)
    {
        $this->webhook = $webhook;
        $this->event = $event;
        $this->payload = $payload;
        $this->createdAt = $createdAt;
        $this->earliestAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWebhook(): Webhook
    {
        return $this->webhook;
    }

    public function getEvent(): WebhookEvent
    {
        return $this->event;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getState(): WebhookDeliveryState
    {
        return $this->state;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEarliestAt(): \DateTimeImmutable
    {
        return $this->earliestAt;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function succeeded(\DateTimeImmutable $moment): void
    {
        ++$this->attempts;
        $this->state = WebhookDeliveryState::Delivered;
        $this->deliveredAt = $moment;
        $this->lastError = null;
    }

    /**
     * Hält einen Fehlschlag fest und legt fest, wann der nächste Versuch frühestens läuft.
     */
    public function failed(\DateTimeImmutable $moment, string $reason, ?\DateTimeImmutable $retryAt): void
    {
        ++$this->attempts;
        // 255 ist die Länge der Spalte.
        $this->lastError = mb_substr($reason, 0, 255);
        $this->state = $retryAt instanceof \DateTimeImmutable ? WebhookDeliveryState::Pending : WebhookDeliveryState::Failed;
        $this->earliestAt = $retryAt ?? $moment;
    }

    /**
     * Stellt eine gescheiterte Zustellung wieder in die Warteschlange — von Hand.
     */
    public function retry(\DateTimeImmutable $moment): void
    {
        $this->state = WebhookDeliveryState::Pending;
        $this->earliestAt = $moment;
    }
}
