<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DashboardPreferenceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Wie ein Konto seine Übersicht eingerichtet hat.
 *
 * Je Konto und Objekt, nicht für alle. Zwei Personen sehen dieselben Zahlen, ordnen sie
 * sich aber verschieden an — und ein Betrachter soll etwas einstellen dürfen, ohne die
 * Ansicht des Verwalters zu ändern.
 *
 * Ohne Eintrag gilt die Vorgabe. Für ein Konto, das nichts eingestellt hat, entsteht
 * keine Zeile; die Tabelle bleibt so groß wie die Zahl derer, die tatsächlich etwas
 * geändert haben.
 *
 * Die Reihenfolge ist eine Liste von Kennungen und keine Fremdschlüsselkette. Ein
 * gelöschter Raum verschwindet damit von selbst aus ihr, ohne dass eine Einstellung eine
 * Löschung aufhielte — und ein neuer Raum, den sie nicht kennt, wird hinten angehängt statt
 * unterschlagen.
 */
#[ORM\Entity(repositoryClass: DashboardPreferenceRepository::class)]
#[ORM\Table(name: 'app_dashboard_preference')]
#[ORM\UniqueConstraint(name: 'uniq_app_dashboard_user_property', columns: ['user_id', 'property_id'])]
class DashboardPreference
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    /** @var list<int> Kennungen der Räume in der gewünschten Reihenfolge */
    #[ORM\Column(type: Types::JSON)]
    private array $roomOrder = [];

    /** @var list<string> Werte aus `CourseMetric` */
    #[ORM\Column(type: Types::JSON)]
    private array $metrics = [];

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $changedAt;

    public function __construct(User $user, Property $property, \DateTimeImmutable $changedAt)
    {
        $this->user = $user;
        $this->property = $property;
        $this->changedAt = $changedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    /**
     * @return list<int>
     */
    public function getRoomOrder(): array
    {
        return $this->roomOrder;
    }

    /**
     * @param list<int> $roomOrder
     */
    public function setRoomOrder(array $roomOrder, \DateTimeImmutable $changedAt): void
    {
        $this->roomOrder = $roomOrder;
        $this->changedAt = $changedAt;
    }

    /**
     * @return list<string>
     */
    public function getMetrics(): array
    {
        return $this->metrics;
    }

    /**
     * @param list<string> $metrics
     */
    public function setMetrics(array $metrics, \DateTimeImmutable $changedAt): void
    {
        $this->metrics = $metrics;
        $this->changedAt = $changedAt;
    }

    public function getChangedAt(): \DateTimeImmutable
    {
        return $this->changedAt;
    }
}
