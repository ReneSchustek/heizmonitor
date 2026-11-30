<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\CostKind;
use App\Enum\ValueOrigin;
use App\Repository\CostRepository;
use App\ValueObject\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Kostenposten einer Abrechnungsperiode.
 *
 * Der Betrag steht als `numeric` in der Datenbank und als Zeichenkette im Programm. In
 * Gleitkomma gehalten summierten sich zwölf Posten zu Cents, die niemand erklären kann.
 *
 * Die Art kommt von der Kostenart, nicht vom Posten. Sie zweimal zu führen hieße, dass
 * sie sich widersprechen kann — und dann wäre nicht zu sagen, welche gilt.
 *
 * Kein Wert ohne Herkunft. Von Hand eingetragen oder aus einem Dokument übernommen ist
 * ein Unterschied, den man später sehen muss.
 */
#[ORM\Entity(repositoryClass: CostRepository::class)]
#[ORM\Table(name: 'app_cost')]
#[ORM\Index(name: 'idx_cost_period', columns: ['period_id'])]
#[Auditable(subjectType: 'cost')]
class Cost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: BillingPeriod::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private BillingPeriod $period;

    #[ORM\ManyToOne(targetEntity: CostCategory::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private CostCategory $category;

    /** Wie die Position auf der Rechnung heißt. */
    #[ORM\Column(length: 160)]
    private string $name;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $amount;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(length: 20, enumType: ValueOrigin::class)]
    private ValueOrigin $origin = ValueOrigin::Manual;

    /**
     * Die Angabe der Abrechnung, aus der dieser Posten entstanden ist.
     *
     * Sie macht aus „importiert" eine nachprüfbare Auskunft: Datei, Seite, Originaltext.
     * Der Verweis hält das Dokument fest (RESTRICT) — verschwände es, bliebe ein Posten
     * ohne Beleg zurück, und das ist genau der Zustand, den die Herkunftsangabe verhindern
     * soll.
     */
    #[ORM\ManyToOne(targetEntity: BillingDocumentValue::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?BillingDocumentValue $source = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(BillingPeriod $period, CostCategory $category, string $name, Money $amount)
    {
        $this->period = $period;
        $this->category = $category;
        $this->name = $name;
        $this->amount = $amount->amount;
        $this->currency = $amount->currency;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPeriod(): BillingPeriod
    {
        return $this->period;
    }

    public function getCategory(): CostCategory
    {
        return $this->category;
    }

    public function setCategory(CostCategory $category): void
    {
        $this->category = $category;
    }

    /**
     * Die Art dieses Postens — sie steht an der Kostenart und nicht hier.
     */
    public function getKind(): CostKind
    {
        return $this->category->getKind();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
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
     * Bindet den Posten an die Angabe, aus der er entstanden ist — und übernimmt damit
     * zugleich die Herkunft. Beides auseinanderlaufen zu lassen hieße, einen importierten
     * Posten führen zu können, der von Hand eingetragen aussieht.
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
}
