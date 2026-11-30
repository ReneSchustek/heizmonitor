<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\CostKind;
use App\ValueObject\BillingBalance;
use App\ValueObject\CostBreakdown;
use App\ValueObject\CostShare;
use App\ValueObject\CostSplit;
use App\ValueObject\Money;
use App\ValueObject\PaymentSum;
use App\ValueObject\Quantity;
use App\ValueObject\RoomCostShare;
use PHPUnit\Framework\TestCase;

/**
 * Die Kostenaufteilung und der Saldo.
 *
 * Der Saldo bekommt ein Wort und nicht nur ein Vorzeichen. „−184,25 €" liest sich je
 * nach Vorzeichenkonvention als Nachzahlung oder als Guthaben; wer sich vertut, plant mit
 * dem falschen Betrag.
 *
 * Die Rundungsdifferenz steht offen da. Sie stillschweigend auf den größten Raum zu
 * buchen wäre die verbreitete Art, eine Abweichung verschwinden zu lassen, die jemand
 * nachrechnet.
 */
final class CostSplitTest extends TestCase
{
    public function testARefusalCarriesNoNumbers(): void
    {
        $split = CostSplit::refused('cost.split_refused.no_costs');

        self::assertFalse($split->isAvailable());
        self::assertNull($split->total());
        self::assertNull($split->roundingDifference());
        self::assertSame([], $split->rooms);
        self::assertSame([], $split->missingRooms);
    }

    public function testARefusalCanNameTheRoomsItIsMissing(): void
    {
        // Nicht „irgendwas fehlt", sondern welcher Raum — sonst sucht der Benutzer.
        $split = CostSplit::refused('cost.split_refused.missing_area', ['Bad', 'Küche']);

        self::assertSame(['Bad', 'Küche'], $split->missingRooms);
    }

    public function testTheRoundingDifferenceIsNamed(): void
    {
        // Drei Räume zu je einem Drittel von 100,00 € ergeben 33,33 € — einen Cent zu wenig.
        $split = CostSplit::of(
            [
                $this->share('Bad', '33.33'),
                $this->share('Küche', '33.33'),
                $this->share('Wohnzimmer', '33.33'),
            ],
            Money::zero('EUR'),
            Money::of('100.00', 'EUR'),
            Quantity::of('300'),
            '50.00',
        );

        self::assertTrue($split->isAvailable());
        self::assertSame('100.00', $split->total()?->amount);
        self::assertSame('-0.01', $split->roundingDifference()?->amount);
    }

    public function testAPositiveBalanceIsCalledCredit(): void
    {
        $breakdown = $this->breakdown('1000.00', '1200.00');

        self::assertTrue($breakdown->isRefund());
        self::assertSame('cost.balance.refund', $breakdown->balanceLabel());
    }

    public function testANegativeBalanceIsCalledPayment(): void
    {
        $breakdown = $this->breakdown('1200.00', '1000.00');

        self::assertFalse($breakdown->isRefund());
        self::assertSame('cost.balance.due', $breakdown->balanceLabel());
    }

    public function testAnEvenBalanceIsCalledEven(): void
    {
        // Und nicht „Guthaben von 0,00 €" — das läse sich wie eine Erstattung.
        $breakdown = $this->breakdown('1000.00', '1000.00');

        self::assertFalse($breakdown->isRefund());
        self::assertSame('cost.balance.even', $breakdown->balanceLabel());
    }

    public function testTheKindsAreSummedSeparately(): void
    {
        $breakdown = new CostBreakdown(
            $this->period(),
            [
                new CostShare('Grundkosten', CostKind::Base, Money::of('400.00', 'EUR'), 400),
                new CostShare('Gerätemiete', CostKind::Base, Money::of('100.00', 'EUR'), 100),
                new CostShare('Verbrauchskosten', CostKind::Consumption, Money::of('500.00', 'EUR'), 500),
            ],
            $this->balance('1000.00', '0.00'),
        );

        self::assertSame('500.00', $breakdown->baseCosts()->amount);
        self::assertSame('500.00', $breakdown->consumptionCosts()->amount);
        self::assertSame('0.00', $breakdown->otherCosts()->amount);
        self::assertFalse($breakdown->isEmpty());
    }

    public function testWithoutPostsThereIsNothingToBreakDown(): void
    {
        self::assertTrue($this->breakdown('0.00', '0.00')->isEmpty());
    }

    private function breakdown(string $costs, string $payments): CostBreakdown
    {
        return new CostBreakdown($this->period(), [], $this->balance($costs, $payments));
    }

    private function balance(string $costs, string $payments): BillingBalance
    {
        return new BillingBalance(
            $this->period(),
            Money::of($costs, 'EUR'),
            new PaymentSum(Money::of($payments, 'EUR'), Money::zero('EUR'), Money::zero('EUR'), 12),
        );
    }

    private function share(string $room, string $amount): RoomCostShare
    {
        return new RoomCostShare(
            new Room($this->unit(), $room, 0),
            Quantity::of('100'),
            333,
            '16.67',
            333,
            Money::of($amount, 'EUR'),
            Money::zero('EUR'),
        );
    }

    private function period(): BillingPeriod
    {
        return new BillingPeriod(
            $this->unit(),
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
