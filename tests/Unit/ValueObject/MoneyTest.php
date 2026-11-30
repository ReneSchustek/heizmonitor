<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\Money;
use PHPUnit\Framework\TestCase;

/**
 * Der Geldbetrag.
 *
 * Wer Geld als Gleitkommazahl rechnet, bekommt bei zwölf Monatsabschlägen Cents heraus,
 * die niemand erklären kann. Die Fälle unten sind die, an denen `float` scheitert.
 */
final class MoneyTest extends TestCase
{
    public function testCentsThatDriftInFloatingPointStayExact(): void
    {
        $sum = Money::zero('EUR');

        // 0.1 + 0.2 ist in Gleitkomma nicht 0.3 — hier schon.
        foreach (['0.10', '0.20'] as $amount) {
            $sum = $sum->plus(Money::of($amount, 'EUR'));
        }

        self::assertSame('0.30', $sum->amount);
    }

    public function testAYearOfInstalmentsAddsUpToTheCent(): void
    {
        $sum = Money::zero('EUR');

        for ($month = 0; $month < 12; ++$month) {
            $sum = $sum->plus(Money::of('128.35', 'EUR'));
        }

        self::assertSame('1540.20', $sum->amount);
        self::assertSame('1540.20', Money::of('128.35', 'EUR')->times(12)->amount);
    }

    public function testAThirdDecimalIsRoundedCommercially(): void
    {
        // Ein Betrag mit drei Stellen ist kein Geldbetrag. Er wird beim Anlegen gerundet und
        // ist danach exakt, statt bei jeder Rechnung ein bisschen anders auszufallen.
        self::assertSame('1.24', Money::of('1.235', 'EUR')->amount);
        self::assertSame('1.23', Money::of('1.234', 'EUR')->amount);
        self::assertSame('-1.24', Money::of('-1.235', 'EUR')->amount);
    }

    public function testACommaIsReadAsADecimalPoint(): void
    {
        // Wer einen Betrag eintippt, schreibt hierzulande 128,50.
        self::assertSame('128.50', Money::of('128,50', 'EUR')->amount);
        self::assertSame('128.50', Money::of('  128,50  ', 'EUR')->amount);
    }

    public function testTextIsRefusedInsteadOfBecomingZero(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        // Ein unlesbarer Betrag als 0,00 durchzulassen wäre die schlimmere Antwort: Die
        // Abrechnung sähe vollständig aus und wäre falsch.
        Money::of('etwa hundert', 'EUR');
    }

    public function testTwoCurrenciesAreNotAdded(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Money::of('10.00', 'EUR')->plus(Money::of('10.00', 'CHF'));
    }

    public function testDifferenceAndComparison(): void
    {
        $paid = Money::of('1200.00', 'EUR');
        $due = Money::of('1345.50', 'EUR');

        self::assertSame('-145.50', $paid->minus($due)->amount);
        self::assertTrue($paid->minus($due)->isNegative());
        self::assertSame(-1, $paid->compareTo($due));
        self::assertSame(0, $paid->compareTo(Money::of('1200.00', 'EUR')));
        self::assertTrue($paid->minus($paid)->isZero());
    }

    public function testTheAmountLeavesAsAString(): void
    {
        self::assertSame('12.00', (string) Money::of('12', 'EUR'));
        self::assertSame(12.0, Money::of('12', 'EUR')->asNumber());
    }
}
