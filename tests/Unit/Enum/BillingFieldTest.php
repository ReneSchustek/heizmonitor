<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\BillingField;
use App\Enum\BillingFieldKind;
use App\Enum\CostKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die Angaben einer Heizkostenabrechnung.
 *
 * Nur wenige sind Pflicht. Nicht jede Abrechnung führt einen Wasserzähler, und nicht
 * jede weist ein Guthaben aus; das zur Pflicht zu machen hieße, bei jeder zweiten Rechnung
 * einen Mangel zu melden, der keiner ist.
 *
 * Nicht jeder Betrag wird zum Posten. Die Gesamtkosten sind eine Summe. Sie zusätzlich
 * als Posten zu führen zählte jeden Euro zweimal.
 */
#[CoversClass(BillingField::class)]
final class BillingFieldTest extends TestCase
{
    public function testOnlyWhatOrdersTheDocumentIsMandatory(): void
    {
        self::assertSame(
            [
                BillingField::PeriodStart,
                BillingField::PeriodEnd,
                BillingField::TotalCosts,
                BillingField::AdvancePayments,
            ],
            BillingField::required(),
        );
    }

    public function testAValuePerDeviceIsNeverMandatory(): void
    {
        // Bei einer mehrfachen Angabe sagt das bloße Vorhandensein nichts darüber, ob alle
        // Geräte erfasst sind — als Pflichtfeld wäre sie eine leere Zusicherung.
        foreach (BillingField::cases() as $field) {
            if ($field->isRepeated()) {
                self::assertFalse($field->isRequired(), $field->value.' ist zugleich mehrfach und Pflicht.');
            }
        }
    }

    public function testTheDevicesFieldsAreTheRepeatedOnes(): void
    {
        $repeated = array_values(array_filter(
            BillingField::cases(),
            static fn (BillingField $field): bool => $field->isRepeated(),
        ));

        self::assertSame(
            [
                BillingField::DeviceNumber,
                BillingField::RoomName,
                BillingField::RadiatorOutput,
                BillingField::ConsumptionUnits,
                BillingField::ReferenceDate,
                BillingField::EstimatedValue,
                BillingField::LnMarking,
            ],
            $repeated,
        );
    }

    #[DataProvider('kinds')]
    public function testEachFieldKnowsWhatKindOfValueItHolds(BillingField $field, BillingFieldKind $kind): void
    {
        self::assertSame($kind, $field->kind());
    }

    /**
     * @return iterable<string, array{BillingField, BillingFieldKind}>
     */
    public static function kinds(): iterable
    {
        yield 'Betrag' => [BillingField::TotalCosts, BillingFieldKind::Money];
        yield 'Datum' => [BillingField::PeriodStart, BillingFieldKind::Date];
        yield 'Zahl' => [BillingField::ConsumptionUnits, BillingFieldKind::Number];
        yield 'Text' => [BillingField::DistributionKey, BillingFieldKind::Text];
    }

    public function testOnlyTheTwoCostBlocksBecomeAPost(): void
    {
        self::assertSame(CostKind::Base, BillingField::BaseCosts->costKind());
        self::assertSame(CostKind::Consumption, BillingField::ConsumptionCosts->costKind());

        // Eine Summe ist kein Posten daneben, und eine Vorauszahlung ist kein Kostenposten.
        self::assertNull(BillingField::TotalCosts->costKind());
        self::assertNull(BillingField::AdvancePayments->costKind());
        self::assertNull(BillingField::DeviceNumber->costKind());
    }

    public function testEveryFieldNamesItsTranslationKey(): void
    {
        foreach (BillingField::cases() as $field) {
            self::assertSame('billing.field.'.$field->value, $field->label());
        }
    }
}
