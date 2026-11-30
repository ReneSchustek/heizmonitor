<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\ValueOrigin;
use App\Repository\PaymentRepository;
use App\ValueObject\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein monatlicher Abschlag, gültig ab einem Tag.
 *
 * Eine Änderung überschreibt nichts. Sie beendet den geltenden Satz und legt einen
 * neuen an. Wer den Betrag stattdessen ändern ließe, machte die Vergangenheit falsch: Die
 * Summe des letzten Jahres wäre danach eine andere, ohne dass sich an der Vergangenheit
 * etwas geändert hätte.
 *
 * Die Aufteilung ist eine Angabe, keine Rechnung. Was auf dem Kontoauszug als Wasser
 * und was als Heizung steht, wird übernommen. Ergibt die Summe der Anteile nicht den
 * Gesamtbetrag, bleibt der Unterschied sichtbar stehen — er wird nicht stillschweigend
 * verteilt.
 *
 * Eine Lücke wird nicht überbrückt. Ein Monat ohne gültigen Satz ist ein Monat ohne
 * Abschlag; ihn mit dem Vormonat zu füllen wäre eine erfundene Zahlung.
 */
#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Table(name: 'app_payment')]
#[ORM\Index(name: 'idx_payment_validity', columns: ['unit_id', 'valid_from', 'valid_until'])]
#[Auditable(subjectType: 'payment')]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Unit::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Unit $unit;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $amount;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $waterAmount = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $heatingAmount = null;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $validFrom;

    /** Leer heißt: gilt weiter. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    #[ORM\Column(length: 20, enumType: ValueOrigin::class)]
    private ValueOrigin $origin = ValueOrigin::Manual;

    /**
     * Die Angabe der Abrechnung, aus der dieser Satz entstanden ist.
     *
     * Der Verweis hält das Dokument fest (RESTRICT): Ein Abschlag, dessen Beleg
     * verschwunden ist, behauptet mehr, als er zeigen kann.
     */
    #[ORM\ManyToOne(targetEntity: BillingDocumentValue::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?BillingDocumentValue $source = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(Unit $unit, Money $amount, \DateTimeImmutable $validFrom)
    {
        $this->unit = $unit;
        $this->amount = $amount->amount;
        $this->currency = $amount->currency;
        $this->validFrom = $validFrom->setTime(0, 0);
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

    public function getAmount(): Money
    {
        return Money::of($this->amount, $this->currency);
    }

    public function setAmount(Money $amount): void
    {
        $this->amount = $amount->amount;
        $this->currency = $amount->currency;
    }

    public function getWaterAmount(): ?Money
    {
        return null === $this->waterAmount ? null : Money::of($this->waterAmount, $this->currency);
    }

    public function setWaterAmount(?Money $amount): void
    {
        $this->waterAmount = $amount?->amount;
    }

    public function getHeatingAmount(): ?Money
    {
        return null === $this->heatingAmount ? null : Money::of($this->heatingAmount, $this->currency);
    }

    public function setHeatingAmount(?Money $amount): void
    {
        $this->heatingAmount = $amount?->amount;
    }

    /**
     * Was die genannten Anteile nicht abdecken.
     *
     * Der Rest wird ausgewiesen und nicht verteilt: Wer ihn stillschweigend auf Wasser und
     * Heizung aufschlüge, erfände eine Aufteilung, die auf keinem Kontoauszug steht.
     */
    public function rest(): Money
    {
        $rest = $this->getAmount();

        foreach ([$this->getWaterAmount(), $this->getHeatingAmount()] as $part) {
            if (null !== $part) {
                $rest = $rest->minus($part);
            }
        }

        return $rest;
    }

    public function getValidFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function setValidFrom(\DateTimeImmutable $validFrom): void
    {
        $this->validFrom = $validFrom->setTime(0, 0);
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    /**
     * Beendet den Satz. Der Betrag bleibt, wie er war — geändert wird nur, bis wann er galt.
     */
    public function endAt(\DateTimeImmutable $day): void
    {
        $this->validUntil = $day->setTime(0, 0);
    }

    public function getOrigin(): ValueOrigin
    {
        return $this->origin;
    }

    public function setOrigin(ValueOrigin $origin): void
    {
        $this->origin = $origin;
    }

    public function getSource(): ?BillingDocumentValue
    {
        return $this->source;
    }

    /**
     * Bindet den Satz an die Angabe, aus der er entstanden ist, und setzt damit zugleich
     * die Herkunft.
     */
    public function setSource(BillingDocumentValue $source): void
    {
        $this->source = $source;
        $this->origin = ValueOrigin::Imported;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    /**
     * Ob dieser Satz an diesem Tag galt — beide Randtage eingeschlossen.
     */
    public function coversDay(\DateTimeImmutable $day): bool
    {
        $date = $day->setTime(0, 0);

        return $date >= $this->validFrom && (null === $this->validUntil || $date <= $this->validUntil);
    }
}
