<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\ValueObject\Quantity;
use App\ValueObject\WaterUsage;
use PHPUnit\Framework\TestCase;

/**
 * Der Wasserverbrauch einer Periode.
 *
 * Tages- und Monatswerte sind Mittel. Aus einer Periodenablesung folgt kein
 * Tagesverlauf; die Zahl sagt „so viel im Schnitt je Tag" und nicht „so viel gestern".
 *
 * Verglichen wird der Tageswert. Zwei verschieden lange Perioden roh
 * gegeneinanderzustellen ergäbe eine Veränderung, die nur die Länge abbildet.
 */
final class WaterUsageTest extends TestCase
{
    public function testTheDailyAndMonthlyValuesAreAverages(): void
    {
        // 36,500 m³ in hundert Tagen: 0,365 je Tag und 10,950 je dreißig Tage.
        $usage = $this->usage('36.5', '2025-01-01', '2025-04-10');

        self::assertSame('0.365', $usage->perDay()->amount);
        self::assertSame('10.950', $usage->perMonth()->amount);
        self::assertSame('m³', $usage->perDay()->unit);
    }

    public function testTheComparisonUsesTheDailyValueAndNotTheRawTotal(): void
    {
        // Gleicher Tagesverbrauch, verschieden lange Perioden: roh sähe das nach einem
        // Rückgang um fast drei Viertel aus, je Tag ist es keiner.
        $long = $this->usage('36.6', '2024-01-01', '2024-12-31');
        $short = $this->usage('10', '2025-01-01', '2025-04-10');

        self::assertSame(0.1, $long->perDay()->asNumber());
        self::assertSame(0.1, $short->perDay()->asNumber());
        self::assertSame(0.0, $short->changeFrom($long)->percent());
    }

    public function testWithoutAPreviousPeriodThereIsNoChange(): void
    {
        self::assertNull($this->usage('36.5', '2025-01-01', '2025-04-10')->changeFrom(null)->percent());
    }

    public function testADecliningMeterIsReportedAndNotSuppressed(): void
    {
        $usage = $this->usage('36.5', '2025-01-01', '2025-04-10', '1200', '40');

        self::assertTrue($usage->hasDecliningReading());
        self::assertSame(1, $usage->devices());
    }

    public function testARisingMeterIsNoFinding(): void
    {
        $usage = $this->usage('36.5', '2025-01-01', '2025-04-10', '1200', '1236.5');

        self::assertFalse($usage->hasDecliningReading());
    }

    public function testTheKindIsCarriedAlong(): void
    {
        // Warm und kalt bleiben getrennt; ohne die Art wäre die Reihe nicht zuzuordnen.
        self::assertSame(MeterKind::HotWaterMeter, $this->usage('36.5', '2025-01-01', '2025-04-10')->kind);
    }

    private function usage(
        string $total,
        string $from,
        string $until,
        ?string $start = null,
        ?string $end = null,
    ): WaterUsage {
        $period = $this->period($from, $until);
        $reading = new MeterReading($this->device(), $period, Quantity::of($total, 'm³'));

        if (null !== $start && null !== $end) {
            $reading->setStartValue(Quantity::of($start, 'm³'));
            $reading->setEndValue(Quantity::of($end, 'm³'));
        }

        return new WaterUsage($period, MeterKind::HotWaterMeter, Quantity::of($total, 'm³'), [$reading], false);
    }

    private function device(): MeterDevice
    {
        return new MeterDevice($this->unit(), 'W-1', MeterKind::HotWaterMeter);
    }

    private function period(string $from, string $until): BillingPeriod
    {
        return new BillingPeriod($this->unit(), 'Abrechnung', new \DateTimeImmutable($from), new \DateTimeImmutable($until));
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
