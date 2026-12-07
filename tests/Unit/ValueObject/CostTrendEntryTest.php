<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use App\ValueObject\CostTrendEntry;
use App\ValueObject\Money;
use App\ValueObject\PaymentSum;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Der Preis je Verbrauchseinheit.
 *
 * Das ist die Zahl, an der ein steigender Preis sichtbar wird — unabhängig vom eigenen
 * Verbrauch. Eine gestiegene Gesamtsumme kann am eigenen Verhalten liegen; ein gestiegener
 * Preis je Einheit liegt es nicht.
 *
 * Kein Betrag driftet durch Gleitkomma. Die Rechnung läuft über `Money` und damit über
 * Zeichenketten; das Ergebnis lässt sich von Hand nachrechnen.
 */
final class CostTrendEntryTest extends TestCase
{
    public function testThePriceIsTheCostsDividedByTheUnits(): void
    {
        // 1.100,00 € auf 550 Einheiten sind glatte zwei Euro je Einheit.
        $entry = $this->entry('1100.00', '550');

        self::assertSame('2.00', $entry->pricePerUnit()?->amount);
    }

    public function testTheDivisionRoundsCommerciallyAndDoesNotDrift(): void
    {
        // 1.000,00 € auf 300 Einheiten sind 3,3333… — kaufmännisch gerundet 3,33.
        $entry = $this->entry('1000.00', '300');

        self::assertSame('3.33', $entry->pricePerUnit()?->amount);
    }

    public function testFractionalUnitsAreNotRoundedAway(): void
    {
        // 1.000,00 € auf 412,5 Einheiten: 2,4242… — und nicht 1000 durch 412.
        $entry = $this->entry('1000.00', '412.5');

        self::assertSame('2.42', $entry->pricePerUnit()?->amount);
    }

    public function testWithoutReadingsThereIsNoPrice(): void
    {
        // Leer ist nicht null: Ohne Ablesung gibt es keinen Preis und keine Null.
        self::assertNull($this->entry('1100.00', null)->pricePerUnit());
    }

    public function testWithoutCostsThereIsNoPriceEither(): void
    {
        self::assertNull($this->entry('0.00', '550')->pricePerUnit());
    }

    public function testZeroUnitsGiveNoPrice(): void
    {
        // Sonst teilte die Rechnung durch null.
        self::assertNull($this->entry('1100.00', '0')->pricePerUnit());
    }

    public function testAQuantityThatRoundsToZeroGivesNoPrice(): void
    {
        // Eine Menge unterhalb der dritten Nachkommastelle ist null; durch sie zu teilen
        // ergäbe einen Preis, der nur von einer Rundung lebt.
        self::assertNull($this->entry('1100.00', '0.0004')->pricePerUnit());
    }

    public function testBaseCostsDoNotEnterThePrice(): void
    {
        // 1.100,00 € insgesamt, davon 660,00 € nach Verbrauch: Nur sie hängen an den Einheiten.
        self::assertSame('1.20', $this->entry('1100.00', '550', '660.00')->pricePerUnit()?->amount);
    }

    public function testTheBalanceIsPaymentsMinusCosts(): void
    {
        $entry = new CostTrendEntry(
            $this->period(),
            Money::of('1100.00', 'EUR'),
            new PaymentSum(Money::of('1020.00', 'EUR'), Money::zero('EUR'), Money::zero('EUR'), 12),
            null,
            Money::zero('EUR'),
        );

        self::assertSame('-80.00', $entry->balance()->amount);
    }

    private function entry(string $costs, ?string $units, ?string $consumptionCosts = null): CostTrendEntry
    {
        return new CostTrendEntry(
            $this->period(),
            Money::of($costs, 'EUR'),
            new PaymentSum(Money::zero('EUR'), Money::zero('EUR'), Money::zero('EUR'), 0),
            null === $units ? null : Quantity::of($units),
            Money::of($consumptionCosts ?? $costs, 'EUR'),
        );
    }

    private function period(): BillingPeriod
    {
        return new BillingPeriod(
            new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung'),
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
    }
}
