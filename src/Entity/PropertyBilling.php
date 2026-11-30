<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Repository\PropertyBillingRepository;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Die Summen der Liegenschaft für eine Abrechnungsperiode.
 *
 * Ausschließlich Summen, das ist die harte Grenze. Aus einer
 * Hausabrechnung werden keine Namen übernommen, keine Wohnungskennungen und keine
 * Einzelverbräuche fremder Parteien. Das gilt auch dann, wenn sie im Dokument stehen: Wer
 * sie speichert, verarbeitet personenbezogene Daten Dritter ohne jeden Anlass.
 *
 * Diese Klasse hat deshalb kein Feld, in das so etwas passte — und eine Prüfung hält
 * das fest. Ein Freitextfeld für „Bemerkung" gibt es aus demselben Grund nicht: Es wäre die
 * Stelle, an der die Namen doch landen.
 *
 * Die Zahlen werden eingetragen, nicht errechnet. Sie stehen auf der Hausabrechnung; sie
 * aus den eigenen Werten hochzurechnen ergäbe eine Liegenschaftssumme, die niemand
 * abgerechnet hat.
 */
#[ORM\Entity(repositoryClass: PropertyBillingRepository::class)]
#[ORM\Table(name: 'app_property_billing')]
#[ORM\UniqueConstraint(name: 'uniq_property_billing_period', columns: ['period_id'])]
#[Auditable(subjectType: 'property_billing')]
class PropertyBilling
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: BillingPeriod::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private BillingPeriod $period;

    /** Die Heizkosten der ganzen Liegenschaft, wie die Hausabrechnung sie ausweist. */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $heatingCosts;

    /** Die Wasserkosten der ganzen Liegenschaft. */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $waterCosts;

    /** Die Verbrauchseinheiten aller Parteien zusammen — eine Summe, keine Aufstellung. */
    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3)]
    private string $totalUnits;

    public function __construct(BillingPeriod $period, Money $heatingCosts, Money $waterCosts, Quantity $totalUnits)
    {
        $this->period = $period;
        $this->heatingCosts = $heatingCosts->amount;
        $this->waterCosts = $waterCosts->amount;
        $this->totalUnits = $totalUnits->amount;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPeriod(): BillingPeriod
    {
        return $this->period;
    }

    public function getHeatingCosts(): Money
    {
        return Money::of($this->heatingCosts, $this->currency());
    }

    public function setHeatingCosts(Money $heatingCosts): void
    {
        $this->heatingCosts = $heatingCosts->amount;
    }

    public function getWaterCosts(): Money
    {
        return Money::of($this->waterCosts, $this->currency());
    }

    public function setWaterCosts(Money $waterCosts): void
    {
        $this->waterCosts = $waterCosts->amount;
    }

    public function getTotalCosts(): Money
    {
        return $this->getHeatingCosts()->plus($this->getWaterCosts());
    }

    public function getTotalUnits(): Quantity
    {
        return Quantity::of($this->totalUnits);
    }

    public function setTotalUnits(Quantity $totalUnits): void
    {
        $this->totalUnits = $totalUnits->amount;
    }

    private function currency(): string
    {
        return $this->period->getProperty()->getCurrency();
    }
}
