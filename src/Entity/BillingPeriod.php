<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\BillingPeriodState;
use App\Repository\BillingPeriodRepository;
use App\ValueObject\PaymentSum;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Der Zeitraum, nach dem abgerechnet wird.
 *
 * Kein Kalenderjahr. Eine Abrechnung kann vom 1. Dezember bis zum 30. November laufen;
 * ein Modell, das ein Jahr als Zahl führte, wäre dafür falsch. Eine Periode ist
 * ein Zeitraum mit Namen, taggenau begrenzt und einschließlich beider Randtage.
 *
 * Sie hängt an der Einheit, nicht am Objekt. Zwei Wohnungen eines Hauses können bei
 * verschiedenen Versorgern und mit verschiedenen Stichtagen abgerechnet werden.
 *
 * Lücken sind erlaubt, Überschneidungen nicht. Eine Lücke ist ein Zeitraum, für den
 * keine Abrechnung vorliegt — das kommt vor und wird angezeigt. Zwei Perioden über
 * denselben Tag dagegen wären zwei Wahrheiten über dieselbe Rechnung.
 *
 * Abgeschlossen heißt gesperrt. Wer sie wieder öffnet, tut das absichtlich, und der
 * Vorgang steht im Änderungsprotokoll.
 */
#[ORM\Entity(repositoryClass: BillingPeriodRepository::class)]
#[ORM\Table(name: 'app_billing_period')]
#[ORM\Index(name: 'idx_billing_period_range', columns: ['unit_id', 'starts_on', 'ends_on'])]
#[Auditable(subjectType: 'billing_period')]
class BillingPeriod
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Unit::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Unit $unit;

    #[ORM\Column(length: 120)]
    private string $name;

    /** Der erste Tag der Periode — er gehört dazu. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startsOn;

    /** Der letzte Tag der Periode — auch er gehört dazu. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $endsOn;

    #[ORM\Column(length: 20, enumType: BillingPeriodState::class)]
    private BillingPeriodState $state = BillingPeriodState::Running;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    /**
     * Die Abschläge, wie sie beim Abschluss standen. Sie gehören zur Einheit und bleiben
     * änderbar; ohne diese Abschrift verschöbe eine spätere Änderung den Saldo.
     *
     * @var array{total: string, water: string, heating: string, months: int, missing: list<string>}|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $paymentSnapshot = null;

    public function __construct(Unit $unit, string $name, \DateTimeImmutable $startsOn, \DateTimeImmutable $endsOn)
    {
        $this->unit = $unit;
        $this->name = $name;
        $this->startsOn = $startsOn->setTime(0, 0);
        $this->endsOn = $endsOn->setTime(0, 0);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUnit(): Unit
    {
        return $this->unit;
    }

    public function getProperty(): Property
    {
        return $this->unit->getProperty();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getStartsOn(): \DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function setStartsOn(\DateTimeImmutable $startsOn): void
    {
        $this->startsOn = $startsOn->setTime(0, 0);
    }

    public function getEndsOn(): \DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function setEndsOn(\DateTimeImmutable $endsOn): void
    {
        $this->endsOn = $endsOn->setTime(0, 0);
    }

    public function getState(): BillingPeriodState
    {
        return $this->state;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    public function isClosed(): bool
    {
        return $this->state->isClosed();
    }

    public function close(\DateTimeImmutable $moment): void
    {
        $this->state = BillingPeriodState::Closed;
        $this->closedAt = $moment;
    }

    /**
     * Hebt die Sperre auf. Der Zeitpunkt des Abschlusses bleibt stehen: Er gehört zur
     * Geschichte dieser Periode, auch wenn sie wieder offen ist.
     */
    public function reopen(): void
    {
        $this->state = BillingPeriodState::Running;
        $this->paymentSnapshot = null;
    }

    public function freezePayments(PaymentSum $payments): void
    {
        $this->paymentSnapshot = $payments->toSnapshot();
    }

    public function getFrozenPayments(): ?PaymentSum
    {
        return null === $this->paymentSnapshot
            ? null
            : PaymentSum::fromSnapshot($this->paymentSnapshot, $this->getProperty()->getCurrency());
    }

    /**
     * Ob dieser Tag in die Periode fällt — beide Randtage eingeschlossen.
     */
    public function covers(\DateTimeImmutable $day): bool
    {
        $date = $day->setTime(0, 0);

        return $date >= $this->startsOn && $date <= $this->endsOn;
    }

    /**
     * Der Zeitraum als Halboffenes für die Auswertung: Der Tag nach dem letzten.
     *
     * Die Auswertung rechnet mit `from <= x < until`; eine Periode dagegen nennt ihren
     * letzten Tag. Die Umrechnung steht hier und nicht an jeder Aufrufstelle.
     */
    public function endOfRange(): \DateTimeImmutable
    {
        return $this->endsOn->modify('+1 day');
    }

    /**
     * Wie viele Tage die Periode umfasst — beide Randtage mitgezählt.
     */
    public function days(): int
    {
        return (int) $this->startsOn->diff($this->endsOn)->days + 1;
    }
}
