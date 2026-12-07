<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Enum\BillingField;
use App\Enum\BillingFieldKind;

/**
 * Was eine Prüfung der Abrechnung zur Verfügung hat.
 *
 * Ohne Datenbank prüfbar. Eine Prüfregel bekommt ihre Eingaben als Wertobjekt; damit
 * lässt sich jeder Befund von Hand nachvollziehen — und genau das muss er, denn er steht
 * später in einem Papier, das jemand einem Abrechner vorlegt.
 *
 * Erkannte Werte kommen ausschließlich aus dem Dokument. Was der Auswerter nicht
 * gefunden hat, gibt es hier nicht; hergeleitet oder aus dem Vorjahr übernommen wird nichts.
 */
final readonly class ReviewInput
{
    /**
     * @param array<string, list<BillingDocumentValue>> $values       je Feldschlüssel, in Fundreihenfolge
     * @param list<Cost>                                $costs        die erfassten Posten der Periode
     * @param list<MeterReading>                        $readings     die Ablesungen der Periode
     * @param list<MeterDevice>                         $devices      die Erfassungsgeräte der Einheit
     * @param list<Room>                                $rooms        die Räume der Einheit
     * @param list<ChainDefect>                         $chainDefects Widersprüche der Gerätekette
     */
    public function __construct(
        public BillingPeriod $period,
        public ?BillingDocument $document,
        public array $values,
        public array $costs,
        public PaymentSum $payments,
        public array $readings,
        public array $devices,
        public array $rooms,
        public array $chainDefects,
        /** Der abgerechnete Gesamtverbrauch dieser Periode. */
        public ?Quantity $consumption,
        /** Der abgerechnete Gesamtverbrauch der Vorperiode. */
        public ?Quantity $previousConsumption,
        public ReviewThresholds $thresholds,
        /** Wie viele Tage die Vorperiode umfasst; ohne Angabe so viele wie diese. */
        public ?int $previousDays = null,
    ) {
    }

    public function currency(): string
    {
        return $this->period->getProperty()->getCurrency();
    }

    /**
     * Die erkannten Werte eines Feldes, in der Reihenfolge ihres Auftretens.
     *
     * @return list<BillingDocumentValue>
     */
    public function valuesOf(BillingField $field): array
    {
        return array_values(array_filter(
            $this->values[$field->value] ?? [],
            static fn (BillingDocumentValue $value): bool => $value->counts(),
        ));
    }

    public function firstOf(BillingField $field): ?BillingDocumentValue
    {
        return $this->valuesOf($field)[0] ?? null;
    }

    /**
     * Ein Betrag aus dem Dokument — oder nichts, wenn er dort nicht steht.
     */
    public function moneyOf(BillingField $field): ?Money
    {
        $raw = $this->rawOf($field, BillingFieldKind::Money);

        return null === $raw ? null : Money::of($raw, $this->currency());
    }

    public function dateOf(BillingField $field): ?\DateTimeImmutable
    {
        $raw = $this->rawOf($field, BillingFieldKind::Date);

        if (null === $raw) {
            return null;
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

        return false === $day ? null : $day;
    }

    public function textOf(BillingField $field): ?string
    {
        return $this->rawOf($field, BillingFieldKind::Text);
    }

    /**
     * Der maßgebliche Rohwert eines Feldes — der korrigierte, wenn es einen gibt.
     *
     * Nur Werte der passenden Art. Ein Textfeld als Betrag zu lesen ergäbe eine Zahl,
     * die niemand eingetragen hat.
     */
    private function rawOf(BillingField $field, BillingFieldKind $kind): ?string
    {
        if ($field->kind() !== $kind) {
            return null;
        }

        $value = $this->firstOf($field)?->effectiveValue();

        return null === $value || '' === trim($value) ? null : trim($value);
    }
}
