<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Tests\Support\BuildsForecastInput;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Was ein Hochrechnungsverfahren zur Verfügung hat.
 *
 * Der Stichtag ist der Kern dieser Klasse. Ohne ihn ist nicht zu sagen, welchen Teil der
 * Periode ein Zwischenstand abdeckt — und eine Hochrechnung, die „heute" unterstellt,
 * während der Stand von vor zwei Monaten ist, liefert eine Zahl, die niemand nachrechnen
 * kann.
 */
final class ForecastInputTest extends TestCase
{
    use BuildsForecastInput;

    public function testTheDayOfTheReadingCountsAsCovered(): void
    {
        self::assertSame(1, $this->input('10', self::PERIOD_FROM)->elapsedDays());
        self::assertSame(50, $this->input('10', self::HALF_WAY)->elapsedDays());
        self::assertSame(100, $this->input('10', self::PERIOD_UNTIL)->elapsedDays());
    }

    public function testAReadingAfterTheEndCoversAtMostThePeriod(): void
    {
        // Ein Stichtag hinter dem Periodenende ergäbe sonst einen Anteil über eins und
        // damit eine Hochrechnung unter dem bereits Abgelesenen.
        $input = $this->input('10', '2025-12-31');

        self::assertSame(100, $input->elapsedDays());
        self::assertSame(0, $input->remainingDays());
        self::assertSame(1.0, $input->elapsedShare());
    }

    public function testWithoutADateThereIsNoCoverage(): void
    {
        $input = $this->input('10');

        self::assertNull($input->elapsedDays());
        self::assertNull($input->remainingDays());
        self::assertNull($input->elapsedShare());
        self::assertFalse($input->hasInterimReading());
    }

    public function testADateBeforeTheStartCoversNothing(): void
    {
        self::assertNull($this->input('10', '2024-12-31')->elapsedDays());
    }

    public function testOnlyMeasuredPeriodsAreSupportingPoints(): void
    {
        $input = $this->input(null, null, [$this->unmeasuredYear(), $this->closedYear('730')]);

        self::assertCount(1, $input->measuredHistory());
        self::assertSame('730.000', $input->measuredHistory()[0]->total?->amount);
    }

    public function testTheDailyAverageIsWeightedByLength(): void
    {
        // 365 Einheiten in 181 Tagen und 730 in 365 ergeben 1095 in 546 Tagen. Ungewichtet
        // wäre das Mittel aus 2,017 und 2,000 — hier zählt die längere Periode mehr.
        $input = $this->input(null, null, [
            $this->closedYear('365', '2022-01-01', '2022-06-30'),
            $this->closedYear('730'),
        ]);

        self::assertSame('2.005', $input->historicalDailyAverage()?->amount);
    }

    public function testWithoutHistoryThereIsNoAverage(): void
    {
        self::assertNull($this->input()->historicalDailyAverage());
        self::assertNull($this->input(null, null, [$this->unmeasuredYear()])->historicalDailyAverage());
    }

    public function testAReadingWithoutAValueIsNoReading(): void
    {
        self::assertFalse($this->input(null, self::HALF_WAY)->hasInterimReading());
        self::assertTrue($this->input('0', self::HALF_WAY)->hasInterimReading());
    }

    public function testThePeriodLengthIsNeverZero(): void
    {
        // Sonst teilte jedes Verfahren durch null.
        self::assertSame(100, $this->input()->totalDays());
    }

    public function testTheReadingKeepsItsQuantity(): void
    {
        $input = $this->input('284.5', self::HALF_WAY);

        self::assertInstanceOf(Quantity::class, $input->soFar);
        self::assertSame('284.500', $input->soFar->amount);
    }
}
