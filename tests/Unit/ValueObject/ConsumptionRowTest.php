<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ConsumptionTrend;
use App\Enum\MeterKind;
use App\Tests\Support\AssignsIds;
use App\ValueObject\ConsumptionCell;
use App\ValueObject\ConsumptionRow;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Die Entwicklung eines Raums über die Abrechnungsperioden.
 *
 * Das Leitbeispiel: Wohnzimmer 313 → 643, ohne dass
 * sich am Heizen etwas geändert hätte. Was die Anwendung daraus macht, steht hier.
 *
 * Eine nicht gemessene Periode geht nirgends als Null ein. Weder ins Mittel noch in den
 * Trend noch in eine Prozentzahl — sie wäre dort ein Verbrauch, den niemand gemessen hat.
 */
final class ConsumptionRowTest extends TestCase
{
    use AssignsIds;

    public function testTheCaseFromTheOriginalDescription(): void
    {
        // 313 → 643 ist eine Verdopplung und wird auch so ausgewiesen.
        $row = $this->row(['313', '643']);

        self::assertSame('313.000', $row->first()?->total?->amount);
        self::assertSame('643.000', $row->latest()?->total?->amount);
        self::assertSame(330.0, $row->recent()->absolute());
        self::assertEqualsWithDelta(105.4, (float) $row->recent()->percent(), 0.1);
        self::assertSame(ConsumptionTrend::Rising, $row->trend());
        self::assertSame('478.000', $row->average()?->amount);
    }

    public function testAnUnmeasuredPeriodIsNoZero(): void
    {
        // Sie geht weder ins Mittel noch in den Trend ein. Als Null gerechnet ergäbe sie
        // einen Rückgang auf null, den es nicht gab.
        $row = $this->row(['313', null, '643']);

        self::assertCount(3, $row->cells);
        self::assertCount(2, $row->measured());
        self::assertSame('478.000', $row->average()?->amount);
        self::assertSame(330.0, $row->recent()->absolute());
    }

    public function testASingleValueHasNoChangeAndNoTrend(): void
    {
        $row = $this->row(['313']);

        self::assertFalse($row->recent()->isKnown());
        self::assertFalse($row->overall()->isKnown());
        self::assertSame(ConsumptionTrend::Unknown, $row->trend());
        self::assertSame('313.000', $row->average()?->amount);
    }

    public function testARowWithoutAnyValueHasNoAverage(): void
    {
        // Null wäre ein Verbrauch von null; hier wurde gar nichts gemessen.
        $row = $this->row([null, null]);

        self::assertFalse($row->hasValues());
        self::assertNull($row->average());
        self::assertNull($row->latest());
        self::assertNull($row->first());
        self::assertSame(ConsumptionTrend::Unknown, $row->trend());
    }

    public function testTheRecentChangeLooksAtTheLastTwoMeasuredPeriods(): void
    {
        // Nicht an die letzten beiden Spalten: Dazwischen kann eine ungemessene liegen.
        $row = $this->row(['100', '200', null]);

        self::assertSame(100.0, $row->recent()->absolute());
        self::assertSame(100.0, $row->recent()->percent());
    }

    public function testTheOverallChangeLooksFromTheFirstToTheLast(): void
    {
        $row = $this->row(['100', '400', '200']);

        self::assertSame(100.0, $row->overall()->absolute());
        self::assertSame(-200.0, $row->recent()->absolute());
        self::assertSame(ConsumptionTrend::Rising, $row->trend());
    }

    public function testASmallMovementIsNoDirection(): void
    {
        // Ein Prozent liegt unter der Schwelle von zwei Prozent und ist Rauschen. „Steigend"
        // wäre dort eine Behauptung.
        self::assertSame(ConsumptionTrend::Steady, $this->row(['100', '101'])->trend());
        self::assertSame(ConsumptionTrend::Falling, $this->row(['100', '90'])->trend());
    }

    public function testAZeroBeforeGivesNoPercentage(): void
    {
        // „Plus unendlich" ist keine Auskunft.
        $row = $this->row(['0', '643']);

        self::assertSame(643.0, $row->recent()->absolute());
        self::assertNull($row->recent()->percent());
        self::assertSame(ConsumptionTrend::Unknown, $row->trend());
    }

    public function testAnEstimateAnywhereMarksTheRow(): void
    {
        $row = $this->row(['313', '643'], estimatedAt: 1);

        self::assertTrue($row->hasEstimate());
        self::assertTrue($row->latest()?->changeIsEstimated($row->first()));
    }

    public function testACellIsFoundByItsPeriod(): void
    {
        $row = $this->row(['313', '643']);
        $periodId = (int) $row->cells[1]->period->getId();

        self::assertSame($row->cells[1], $row->cellOf($periodId));
        self::assertNull($row->cellOf(999999));
    }

    public function testTheRowKnowsWhetherItHasARoom(): void
    {
        self::assertFalse($this->row(['313'])->isUnassigned());
        self::assertTrue((new ConsumptionRow(null, []))->isUnassigned());
    }

    /**
     * @param list<?string> $totals eine Angabe je Periode, `null` für „nicht gemessen"
     */
    private function row(array $totals, ?int $estimatedAt = null): ConsumptionRow
    {
        $cells = [];

        foreach ($totals as $index => $total) {
            $period = $this->period($index);

            if (null === $total) {
                $cells[] = ConsumptionCell::unmeasured($period);

                continue;
            }

            $quantity = Quantity::of($total);
            $cells[] = new ConsumptionCell(
                $period,
                $quantity,
                $quantity->scaledTo(max($period->days(), 1), 30),
                [$this->reading($period, $quantity)],
                $estimatedAt === $index,
                false,
            );
        }

        return new ConsumptionRow($this->room(), $cells);
    }

    private function reading(BillingPeriod $period, Quantity $total): MeterReading
    {
        return new MeterReading(new MeterDevice($this->unit(), '11654649', MeterKind::HeatCostAllocator), $period, $total);
    }

    /**
     * Eine Periode je Abrechnungsjahr, mit Kennung — die Suche nach der Spalte braucht sie.
     */
    private function period(int $index): BillingPeriod
    {
        $start = (new \DateTimeImmutable('2023-12-01'))->modify(\sprintf('+%d years', $index));
        $period = new BillingPeriod(
            $this->unit(),
            \sprintf('Abrechnung %d/%d', 2023 + $index, 2024 + $index),
            $start,
            $start->modify('+1 year')->modify('-1 day'),
        );

        $this->assignId($period, $index + 1);

        return $period;
    }

    private function room(): Room
    {
        static $room = null;

        return $room ??= new Room($this->unit(), 'Wohnzimmer');
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
