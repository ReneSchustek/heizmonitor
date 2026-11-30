<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Angaben, die eine Heizkostenabrechnung führt.
 *
 * Diese Liste ist die gemeinsame Sprache aller Auswerter. Jeder Abrechner nennt eine
 * Angabe anders, und der Jahrgang 2026 anders als der von 2024. Übersetzt wird das im
 * jeweiligen Auswerter; hinter der Schnittstelle heißt jede Angabe so wie hier.
 *
 * Sie ist kein Anspruch auf Vollständigkeit. Was ein Auswerter nicht findet, entsteht
 * nicht — geraten, hergeleitet oder aus dem Vorjahr übernommen wird nichts.
 */
enum BillingField: string
{
    case PeriodStart = 'period_start';
    case PeriodEnd = 'period_end';
    case DeviceNumber = 'device_number';
    case RoomName = 'room_name';
    case RadiatorOutput = 'radiator_output';
    case ConsumptionUnits = 'consumption_units';
    case ReferenceDate = 'reference_date';
    case EstimatedValue = 'estimated_value';
    case LnMarking = 'ln_marking';
    case WaterConsumption = 'water_consumption';
    case BaseCosts = 'base_costs';
    case ConsumptionCosts = 'consumption_costs';
    case TotalCosts = 'total_costs';
    case AdvancePayments = 'advance_payments';
    case AdditionalPayment = 'additional_payment';
    case Credit = 'credit';
    case DistributionKey = 'distribution_key';

    /**
     * Die Heizkosten der ganzen Liegenschaft — nicht die eigenen.
     *
     * Sie stehen auf derselben Seite nebeneinander, und sie meinen Verschiedenes. Wer
     * „Gesamtkosten Heizungsanlage 40.000,00 EUR" für den eigenen Anteil hält, hat sich um
     * das Hundertfache vertan. Aus ihnen entsteht kein Kostenposten; sie sind die Zahl, mit
     * der sich die eigene Verteilung nachrechnen lässt.
     */
    case PropertyHeatingCosts = 'property_heating_costs';

    /** Die Wasserkosten der ganzen Liegenschaft — aus demselben Grund getrennt geführt. */
    case PropertyWaterCosts = 'property_water_costs';

    public function label(): string
    {
        return 'billing.field.'.$this->value;
    }

    /**
     * Ohne diese Angaben ist die Abrechnung nicht einzuordnen.
     *
     * Fehlt eine davon, hebt die Prüfmaske sie hervor und lässt sie von Hand nachtragen.
     * Die übrigen dürfen fehlen: Nicht jede Abrechnung führt einen Wasserzähler, und nicht
     * jede weist ein Guthaben aus.
     */
    public function isRequired(): bool
    {
        return match ($this) {
            self::PeriodStart, self::PeriodEnd, self::TotalCosts, self::AdvancePayments => true,
            default => false,
        };
    }

    /**
     * Ob die Angabe je Erfassungsgerät mehrfach vorkommt.
     *
     * Eine Wohnung hat einen Abrechnungszeitraum, aber acht Heizkostenverteiler. Für die
     * Frage „fehlt hier etwas?" ist der Unterschied entscheidend: Bei einer mehrfachen
     * Angabe sagt das bloße Vorhandensein nichts darüber, ob alle Geräte erfasst sind.
     */
    public function isRepeated(): bool
    {
        return match ($this) {
            self::DeviceNumber, self::RoomName, self::RadiatorOutput, self::ConsumptionUnits,
            self::ReferenceDate, self::EstimatedValue, self::LnMarking => true,
            default => false,
        };
    }

    public function kind(): BillingFieldKind
    {
        return match ($this) {
            self::BaseCosts, self::ConsumptionCosts, self::TotalCosts,
            self::AdvancePayments, self::AdditionalPayment, self::Credit,
            self::PropertyHeatingCosts, self::PropertyWaterCosts => BillingFieldKind::Money,
            self::PeriodStart, self::PeriodEnd, self::ReferenceDate => BillingFieldKind::Date,
            self::RadiatorOutput, self::ConsumptionUnits, self::EstimatedValue,
            self::WaterConsumption => BillingFieldKind::Number,
            self::DeviceNumber, self::RoomName, self::LnMarking,
            self::DistributionKey => BillingFieldKind::Text,
        };
    }

    /**
     * Die Kostenart, unter der dieses Feld bei der Übernahme als Posten entsteht.
     *
     * Was hier `null` liefert, wird nicht zu einem Kostenposten: Die Gesamtkosten sind eine
     * Summe und kein Posten daneben, und eine Gerätenummer ist überhaupt kein Betrag.
     */
    public function costKind(): ?CostKind
    {
        return match ($this) {
            self::BaseCosts => CostKind::Base,
            self::ConsumptionCosts => CostKind::Consumption,
            default => null,
        };
    }

    /**
     * Die Pflichtangaben in der Reihenfolge, in der die Fälle oben stehen.
     *
     * @return list<self>
     */
    public static function required(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $field): bool => $field->isRequired()));
    }
}
