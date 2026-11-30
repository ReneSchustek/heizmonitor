<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\ValueOrigin;
use App\Repository\MeterReadingRepository;
use App\ValueObject\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Was ein Erfassungsgerät in einer Abrechnungsperiode gezählt hat.
 *
 * Ein Schätzwert ist kein abgelesener Wert. Beide dürfen nirgends gleich aussehen — in
 * keiner Liste, keinem Vergleich und keinem Diagramm. Ein Sprung zwischen zwei Perioden
 * erklärt sich häufig allein daraus, dass die eine geschätzt und die andere abgelesen wurde;
 * wer das Kennzeichen unterschlägt, sucht die Ursache anderswo.
 *
 * Der Verbrauch ist der maßgebliche Wert, Start und Ende sind Beiwerk. Ein
 * Heizkostenverteiler wird zum Stichtag zurückgesetzt und weist nur die Einheiten der
 * Periode aus; ein Zähler läuft durch und nennt beide Stände. Beides kommt vor, und der
 * Verbrauch steht in beiden Fällen da.
 *
 * Start und Ende werden nicht zum Verbrauch verrechnet. Wo die Abrechnung eine Differenz
 * ausweist, die nicht zu den Ständen passt, steht sie so da — die Abweichung ist ein Befund
 * für die Abrechnungsprüfung und kein Anlass, den ausgewiesenen Wert zu ersetzen.
 */
#[ORM\Entity(repositoryClass: MeterReadingRepository::class)]
#[ORM\Table(name: 'app_meter_reading')]
#[ORM\UniqueConstraint(name: 'uniq_meter_reading_device_period', columns: ['device_id', 'period_id'])]
#[ORM\Index(name: 'idx_meter_reading_period', columns: ['period_id'])]
#[Auditable(subjectType: 'meter_reading')]
class MeterReading
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MeterDevice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private MeterDevice $device;

    #[ORM\ManyToOne(targetEntity: BillingPeriod::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private BillingPeriod $period;

    /** Der Stand zu Beginn der Periode, sofern die Abrechnung ihn nennt. */
    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3, nullable: true)]
    private ?string $startValue = null;

    /** Der Stand am Ende der Periode, sofern die Abrechnung ihn nennt. */
    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3, nullable: true)]
    private ?string $endValue = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 3)]
    private string $consumption;

    /**
     * Der Tag, auf den sich der Verbrauch bezieht.
     *
     * Für eine Zwischenablesung ist er die Voraussetzung jeder Hochrechnung. Ohne ihn
     * ist nicht zu sagen, welchen Teil der Periode der Wert abdeckt — und eine
     * Hochrechnung, die „heute" unterstellt, während der Stand von vor zwei Monaten ist,
     * liefert eine Zahl, die niemand nachrechnen kann.
     *
     * Leer heißt: Der Wert deckt die ganze Periode ab. So kommt er aus einer Abrechnung.
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $recordedOn = null;

    /** Nicht abgelesen, sondern vom Abrechner geschätzt. */
    #[ORM\Column]
    private bool $estimated = false;

    /** Innerhalb der Periode hat der Nutzer gewechselt — die Abrechnung teilt dann auf. */
    #[ORM\Column]
    private bool $tenantChange = false;

    #[ORM\Column(length: 20, enumType: ValueOrigin::class)]
    private ValueOrigin $origin = ValueOrigin::Manual;

    #[ORM\ManyToOne(targetEntity: BillingDocumentValue::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?BillingDocumentValue $source = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(MeterDevice $device, BillingPeriod $period, Quantity $consumption)
    {
        $this->device = $device;
        $this->period = $period;
        $this->consumption = $consumption->amount;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDevice(): MeterDevice
    {
        return $this->device;
    }

    public function getPeriod(): BillingPeriod
    {
        return $this->period;
    }

    public function getRoom(): ?Room
    {
        return $this->device->getRoom();
    }

    public function getStartValue(): ?Quantity
    {
        return null === $this->startValue ? null : Quantity::of($this->startValue, $this->unit());
    }

    public function setStartValue(?Quantity $startValue): void
    {
        $this->startValue = $startValue?->amount;
    }

    public function getEndValue(): ?Quantity
    {
        return null === $this->endValue ? null : Quantity::of($this->endValue, $this->unit());
    }

    public function setEndValue(?Quantity $endValue): void
    {
        $this->endValue = $endValue?->amount;
    }

    public function getConsumption(): Quantity
    {
        return Quantity::of($this->consumption, $this->unit());
    }

    public function setConsumption(Quantity $consumption): void
    {
        $this->consumption = $consumption->amount;
    }

    public function getRecordedOn(): ?\DateTimeImmutable
    {
        return $this->recordedOn;
    }

    public function setRecordedOn(?\DateTimeImmutable $recordedOn): void
    {
        $this->recordedOn = $recordedOn?->setTime(0, 0);
    }

    /**
     * Ob dieser Wert nur einen Teil der Periode abdeckt.
     *
     * Eine Zwischenablesung ist die Grundlage der Hochrechnung — und in jeder Summe über
     * eine abgeschlossene Periode wäre sie ein zu niedriger Verbrauch.
     */
    public function isInterim(): bool
    {
        return $this->recordedOn instanceof \DateTimeImmutable
            && $this->recordedOn < $this->period->getEndsOn();
    }

    /**
     * Ob der Endstand unter dem Anfangsstand liegt.
     *
     * Das wird hinterfragt und nicht abgewiesen. Ein rückläufiger Zählerstand ist meist
     * ein Gerätewechsel — der neue Zähler beginnt bei null. Die Eingabe zurückzuweisen
     * hieße, einen richtigen Sachverhalt für einen Fehler zu halten.
     */
    public function isDeclining(): bool
    {
        $start = $this->getStartValue();
        $end = $this->getEndValue();

        return $start instanceof Quantity && $end instanceof Quantity && $end->compareTo($start) < 0;
    }

    public function isEstimated(): bool
    {
        return $this->estimated;
    }

    public function setEstimated(bool $estimated): void
    {
        $this->estimated = $estimated;
    }

    public function hasTenantChange(): bool
    {
        return $this->tenantChange;
    }

    public function setTenantChange(bool $tenantChange): void
    {
        $this->tenantChange = $tenantChange;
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
     * Die Differenz aus Anfangs- und Endstand — nur dort, wo beide dastehen.
     *
     * Sie ersetzt den ausgewiesenen Verbrauch nicht. Wo sie von ihm abweicht, ist das ein
     * Befund; eine Anwendung, die stattdessen ihre eigene Zahl nähme, überschriebe genau
     * die Angabe, gegen die geprüft werden soll.
     */
    public function difference(): ?Quantity
    {
        $start = $this->getStartValue();
        $end = $this->getEndValue();

        if (!$start instanceof Quantity || !$end instanceof Quantity) {
            return null;
        }

        return $end->minus($start);
    }

    /**
     * Ob der ausgewiesene Verbrauch von der Differenz der Stände abweicht.
     */
    public function contradictsRange(): bool
    {
        $difference = $this->difference();

        return $difference instanceof Quantity && 0 !== $difference->compareTo($this->getConsumption());
    }

    /**
     * Die Einheit dieses Geräts — sie steht an der Art und nicht hier.
     */
    private function unit(): ?string
    {
        return $this->device->getKind()->unit();
    }
}
