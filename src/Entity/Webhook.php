<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\WebhookEvent;
use App\Repository\WebhookRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Ziel, das über Ereignisse benachrichtigt wird.
 *
 * Ein Webhook geht nach außen. Er trägt deshalb nie mehr, als der Empfänger ohnehin
 * wissen darf: keine Zugangsdaten, keine Koordinaten, keine internen Pfade — dieselbe
 * Zurückhaltung wie bei einer Benachrichtigung.
 *
 * Das Geheimnis liegt verschlüsselt und verlässt die Entität nur über einen Dienst. Aus
 * ihm entsteht die Signatur, mit der der Empfänger prüfen kann, dass der Aufruf von hier
 * kommt.
 *
 * Ein dauerhaft nicht erreichbares Ziel wird abgeschaltet. Ein Webhook, der seit Wochen
 * ins Leere läuft, erzeugt sonst bei jedem Ereignis Last und Protokollzeilen, ohne dass
 * jemand etwas davon hat.
 */
#[ORM\Entity(repositoryClass: WebhookRepository::class)]
#[ORM\Table(name: 'app_webhook')]
#[Auditable(
    subjectType: 'webhook',
    hidden: ['encryptedSecret'],
    ignored: ['lastSuccessAt', 'lastFailureAt', 'lastError', 'consecutiveFailures'],
)]
class Webhook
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

    #[ORM\Column(length: 255)]
    private string $target;

    /** Verschlüsselt. Im Klartext gibt es ihn nur im Augenblick des Signierens. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $encryptedSecret = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $events = [];

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastSuccessAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastFailureAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastError = null;

    /** Wie viele Zustellungen in Folge gescheitert sind. Ein Erfolg setzt sie zurück. */
    #[ORM\Column]
    private int $consecutiveFailures = 0;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(Property $property, string $name, string $target, \DateTimeImmutable $createdAt)
    {
        $this->property = $property;
        $this->name = $name;
        $this->target = $target;
        $this->createdAt = $createdAt;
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

    public function getTarget(): string
    {
        return $this->target;
    }

    public function setTarget(string $target): void
    {
        $this->target = $target;
    }

    public function getEncryptedSecret(): ?string
    {
        return $this->encryptedSecret;
    }

    public function setEncryptedSecret(?string $encryptedSecret): void
    {
        $this->encryptedSecret = $encryptedSecret;
    }

    public function hasSecret(): bool
    {
        return null !== $this->encryptedSecret && '' !== $this->encryptedSecret;
    }

    /**
     * @return list<WebhookEvent>
     */
    public function getEvents(): array
    {
        return array_values(array_filter(array_map(
            static fn (string $event): ?WebhookEvent => WebhookEvent::tryFrom($event),
            $this->events,
        )));
    }

    /**
     * @param list<WebhookEvent> $events
     */
    public function setEvents(array $events): void
    {
        $this->events = array_map(static fn (WebhookEvent $event): string => $event->value, $events);
    }

    public function subscribesTo(WebhookEvent $event): bool
    {
        return \in_array($event->value, $this->events, true);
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

    public function getConsecutiveFailures(): int
    {
        return $this->consecutiveFailures;
    }

    public function succeeded(\DateTimeImmutable $moment): void
    {
        $this->lastSuccessAt = $moment;
        $this->lastError = null;
        $this->consecutiveFailures = 0;
    }

    /**
     * Hält einen Fehlschlag fest. Der Grund wird gekürzt: Eine Fehlermeldung eines fremden
     * Servers kann beliebig lang sein, und die Spalte ist keine Ablage für Fremdtexte.
     */
    public function failed(\DateTimeImmutable $moment, string $reason): void
    {
        $this->lastFailureAt = $moment;
        // 255 ist die Länge der Spalte.
        $this->lastError = mb_substr($reason, 0, 255);
        ++$this->consecutiveFailures;
    }

    /**
     * Schaltet das Ziel ab, weil es dauerhaft nicht erreichbar ist.
     */
    public function disable(): void
    {
        $this->active = false;
    }
}
