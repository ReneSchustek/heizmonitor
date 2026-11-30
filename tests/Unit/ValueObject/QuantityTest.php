<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Die Verbrauchsmenge.
 *
 * Dieselbe Falle wie beim Geld, dieselbe Antwort. Acht Heizkostenverteiler über drei
 * Perioden ergeben in Gleitkomma eine Summe, die sich von der handschriftlich
 * nachgerechneten unterscheidet — und eine Verbrauchssumme, die niemand nachrechnen kann,
 * hilft beim Prüfen einer Abrechnung nicht.
 */
final class QuantityTest extends TestCase
{
    public function testTenthsThatDriftInFloatingPointStayExact(): void
    {
        $sum = Quantity::zero();

        foreach (['0.1', '0.2'] as $amount) {
            $sum = $sum->plus(Quantity::of($amount));
        }

        self::assertSame('0.300', $sum->amount);
    }

    public function testAYearOfWaterReadingsAddsUpExactly(): void
    {
        $sum = Quantity::zero('m³');

        for ($month = 0; $month < 12; ++$month) {
            $sum = $sum->plus(Quantity::of('0.717', 'm³'));
        }

        self::assertSame('8.604', $sum->amount);
    }

    public function testAFourthDecimalIsRoundedCommercially(): void
    {
        self::assertSame('1.235', Quantity::of('1.2345')->amount);
        self::assertSame('1.234', Quantity::of('1.2344')->amount);
        self::assertSame('-1.235', Quantity::of('-1.2345')->amount);
    }

    public function testACommaIsReadAsADecimalPoint(): void
    {
        self::assertSame('412.500', Quantity::of('412,5')->amount);
        self::assertSame('412.500', Quantity::of('  412,5  ')->amount);
    }

    public function testTextIsRefusedInsteadOfBecomingZero(): void
    {
        // Eine unlesbare Zahl als 0 durchzulassen wäre ein erfundener Verbrauch.
        $this->expectException(\InvalidArgumentException::class);

        Quantity::of('etwa vierhundert');
    }

    public function testUnitsThatDoNotMatchAreNotAdded(): void
    {
        // Es gibt keinen Umrechnungsfaktor zwischen Verbrauchseinheiten und Kubikmetern.
        // Einen zu erfinden wäre schlimmer, als die Rechnung abzulehnen.
        $this->expectException(\InvalidArgumentException::class);

        Quantity::of('412')->plus(Quantity::of('8.5', 'm³'));
    }

    public function testTheDimensionlessCountAddsToTheDimensionlessCount(): void
    {
        $sum = Quantity::of('412')->plus(Quantity::of('88'));

        self::assertSame('500.000', $sum->amount);
        self::assertNull($sum->unit);
    }

    public function testTrailingZerosAreDroppedForDisplay(): void
    {
        // „412,000" behauptet eine Genauigkeit, die ein Heizkostenverteiler nicht hat.
        self::assertSame('412', Quantity::of('412')->trimmed());
        self::assertSame('412.5', Quantity::of('412,5')->trimmed());
        self::assertSame('8.375', Quantity::of('8.375')->trimmed());
    }

    public function testComparingAndSubtractingStayExact(): void
    {
        self::assertSame(0, Quantity::of('412')->compareTo(Quantity::of('412.000')));
        self::assertSame(1, Quantity::of('412.001')->compareTo(Quantity::of('412')));
        self::assertSame('-0.001', Quantity::of('412')->minus(Quantity::of('412.001'))->amount);
        self::assertTrue(Quantity::of('412')->minus(Quantity::of('412.001'))->isNegative());
        self::assertTrue(Quantity::zero()->isZero());
    }

    public function testAQuantityIsScaledFromOneDurationToAnother(): void
    {
        // 313 Einheiten in 335 Tagen gegen 643 in 365 ist kein Vergleich; auf dieselbe
        // Dauer gerechnet schon. Der Rohwert bleibt daneben stehen.
        self::assertSame('28.030', Quantity::of('313')->scaledTo(335, 30)->amount);
        self::assertSame('52.849', Quantity::of('643')->scaledTo(365, 30)->amount);
    }

    public function testScalingToTheSameDurationChangesNothing(): void
    {
        self::assertSame('412.000', Quantity::of('412')->scaledTo(30, 30)->amount);
    }

    public function testScalingKeepsTheUnit(): void
    {
        self::assertSame('m³', Quantity::of('8.375', 'm³')->scaledTo(365, 30)->unit);
    }

    public function testTheAverageOfNothingIsNothing(): void
    {
        // Null wäre ein Verbrauch von null, wo gar nichts gemessen wurde.
        self::assertNull(Quantity::average([]));
    }

    public function testTheAverageIsExactAndKeepsTheUnit(): void
    {
        $average = Quantity::average([Quantity::of('313'), Quantity::of('643')]);
        self::assertNotNull($average);
        self::assertSame('478.000', $average->amount);
        self::assertNull($average->unit);

        $water = Quantity::average([Quantity::of('8.375', 'm³'), Quantity::of('9.125', 'm³')]);
        self::assertNotNull($water);
        self::assertSame('8.750', $water->amount);
        self::assertSame('m³', $water->unit);
    }

    public function testTheAverageRoundsCommerciallyAtTheAccuracyOfItsInputs(): void
    {
        // Das Mittel 1,5 wird zu 2 aufgerundet und nicht zu 1 abgeschnitten.
        self::assertSame('2.000', Quantity::average([Quantity::of('1'), Quantity::of('2')])?->amount);
        self::assertSame('0.200', Quantity::average([Quantity::of('0.1'), Quantity::of('0.2')])?->amount);
    }

    public function testTheAverageIsNoMoreAccurateThanItsInputs(): void
    {
        // Ein Heizkostenverteiler zählt in ganzen Einheiten. Ein Mittel wie „260,033" behauptet
        // eine Ablesegenauigkeit, die kein Gerät hergibt.
        $counted = Quantity::average([Quantity::of('260'), Quantity::of('262'), Quantity::of('258')]);
        self::assertSame('260.000', $counted?->amount);

        // Eine Stelle in den Eingangswerten, eine im Mittel.
        $tenths = Quantity::average([Quantity::of('260.1'), Quantity::of('262.2'), Quantity::of('257.8')]);
        self::assertSame('260.000', $tenths?->amount);

        $water = Quantity::average([Quantity::of('8.375', 'm³'), Quantity::of('9.124', 'm³')]);
        self::assertSame('8.750', $water?->amount);
    }

    public function testAveragingDifferentUnitsIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Quantity::average([Quantity::of('412'), Quantity::of('8.375', 'm³')]);
    }

    public function testTheAmountIsAlsoTheStringForm(): void
    {
        self::assertSame('412.000', (string) Quantity::of('412'));
        self::assertSame(412.5, Quantity::of('412,5')->asNumber());
    }
}
