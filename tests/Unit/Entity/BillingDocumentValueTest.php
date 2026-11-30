<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\Property;
use App\Entity\Unit;
use App\Enum\BillingField;
use App\Enum\BillingValueState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Eine einzelne Angabe aus einer Abrechnung.
 *
 * Zwei Zusagen, und beide sind der Grund, warum es diese Entität überhaupt gibt: Ein
 * erkannter Wert ohne Seite entsteht nicht, und eine Korrektur überschreibt den erkannten
 * Wert nicht.
 */
#[CoversClass(BillingDocumentValue::class)]
final class BillingDocumentValueTest extends TestCase
{
    public function testADetectedValueWithoutAPageIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        BillingDocumentValue::detected(
            $this->document(),
            BillingField::TotalCosts,
            0,
            0,
            'Gesamtkosten: 1.100,75 EUR',
            '1100.75',
        );
    }

    public function testADetectedValueCarriesItsFindingPlace(): void
    {
        $value = $this->detected();

        self::assertSame(3, $value->getPage());
        self::assertSame(4, $value->getLineOnPage());
        self::assertSame('Gesamtkosten: 1.100,75 EUR', $value->getRawText());
        self::assertSame('1100.75', $value->getDetectedValue());
        self::assertSame(BillingValueState::Detected, $value->getState());
        self::assertFalse($value->isAdded());
    }

    public function testADetectedValueCountsForNothingUntilSomebodySaysSo(): void
    {
        self::assertFalse($this->detected()->counts());
    }

    public function testACorrectionLeavesTheDetectedValueStanding(): void
    {
        $value = $this->detected();
        $moment = new \DateTimeImmutable('2026-09-03 12:00:00');

        $value->correct('1100.80', $moment, null);

        self::assertSame('1100.75', $value->getDetectedValue());
        self::assertSame('1100.80', $value->getCorrectedValue());
        self::assertSame('1100.80', $value->effectiveValue());
        self::assertSame($moment, $value->getCorrectedAt());
        self::assertSame(BillingValueState::Corrected, $value->getState());
        self::assertTrue($value->counts());
    }

    public function testAConfirmedValueUsesWhatWasDetected(): void
    {
        $value = $this->detected();
        $value->confirm();

        self::assertSame('1100.75', $value->effectiveValue());
        self::assertTrue($value->counts());
    }

    public function testADiscardedValueCountsForNothing(): void
    {
        $value = $this->detected();
        $value->confirm();
        $value->discard();

        self::assertFalse($value->counts());
        self::assertSame(BillingValueState::Discarded, $value->getState());
    }

    public function testAnAddedValueHasNoFindingPlaceAndSaysSo(): void
    {
        $value = BillingDocumentValue::added(
            $this->document(),
            BillingField::AdvancePayments,
            7,
            '1020.00',
            new \DateTimeImmutable('2026-09-03 12:00:00'),
            null,
        );

        self::assertTrue($value->isAdded());
        self::assertNull($value->getPage());
        self::assertNull($value->getDetectedValue());
        self::assertSame('1020.00', $value->effectiveValue());
        self::assertSame(BillingValueState::Corrected, $value->getState());
    }

    private function detected(): BillingDocumentValue
    {
        return BillingDocumentValue::detected(
            $this->document(),
            BillingField::TotalCosts,
            0,
            3,
            'Gesamtkosten: 1.100,75 EUR',
            '1100.75',
            4,
        );
    }

    private function document(): BillingDocument
    {
        $moment = new \DateTimeImmutable('2026-09-03 10:00:00');
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', $moment);

        return new BillingDocument(
            new Unit($property, 'Wohnung'),
            'abrechnung.pdf',
            str_repeat('0', 64),
            1024,
            $moment,
        );
    }
}
