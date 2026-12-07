<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ConsumptionColumn;
use App\Tests\Support\AssignsIds;
use App\ValueObject\ConsumptionCell;
use App\ValueObject\ConsumptionRow;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Wonach die Vergleichstabelle geordnet ist.
 *
 * Der auffälligste Raum steht oben, denn wer nach der Veränderung sortiert, sucht ihn.
 * Zeilen ohne Wert haben dort nichts verloren.
 *
 * Eine geratene Angabe in der Adresszeile ergibt eine Reihenfolge, keine Fehlerseite.
 */
final class ConsumptionSortTest extends TestCase
{
    use AssignsIds;

    public function testAColumnIsReadFromTheQuery(): void
    {
        $sort = ConsumptionSort::fromQuery('prozent');

        self::assertTrue($sort->isColumn(ConsumptionColumn::Percent));
        self::assertSame('prozent', $sort->value());
        self::assertSame('descending', $sort->direction());
    }

    public function testAPeriodIsReadFromTheQuery(): void
    {
        $sort = ConsumptionSort::fromQuery('periode-12');

        self::assertTrue($sort->isPeriod(12));
        self::assertFalse($sort->isColumn(ConsumptionColumn::Room));
        self::assertSame('periode-12', $sort->value());
        self::assertSame('descending', $sort->direction());
    }

    public function testWhatCannotBeReadBecomesTheDefault(): void
    {
        foreach ([null, '', 'unfug', 'periode-', 'periode-abc'] as $value) {
            self::assertTrue(ConsumptionSort::fromQuery($value)->isColumn(ConsumptionColumn::DEFAULT));
        }
    }

    public function testTheRoomColumnKeepsTheChosenOrderAndPutsTheUnassignedLast(): void
    {
        $sort = ConsumptionSort::byColumn(ConsumptionColumn::Room);
        $rows = [
            new ConsumptionRow(null, []),
            $this->row('Wohnzimmer', 2, ['100']),
            $this->row('Bad', 1, ['200']),
        ];

        usort($rows, $sort->compare(...));

        self::assertSame(['Bad', 'Wohnzimmer', null], array_map(static fn (ConsumptionRow $r): ?string => $r->room?->getName(), $rows));
        self::assertSame('ascending', $sort->direction());
    }

    public function testTheMostConspicuousRoomComesFirst(): void
    {
        $sort = ConsumptionSort::byColumn(ConsumptionColumn::Percent);
        $rows = [
            $this->row('Bad', 1, ['100', '110']),
            $this->row('Wohnzimmer', 2, ['313', '643']),
        ];

        usort($rows, $sort->compare(...));

        self::assertSame('Wohnzimmer', $rows[0]->room?->getName());
    }

    public function testRowsWithoutAValueStandAtTheEnd(): void
    {
        // Ein Raum ohne Erfassungsgerät ist kein Raum ohne Verbrauch.
        $sort = ConsumptionSort::byColumn(ConsumptionColumn::Latest);
        $rows = [
            $this->row('Bad', 1, [null]),
            $this->row('Wohnzimmer', 2, ['313']),
        ];

        usort($rows, $sort->compare(...));

        self::assertSame(['Wohnzimmer', 'Bad'], array_map(static fn (ConsumptionRow $r): ?string => $r->room?->getName(), $rows));
    }

    public function testSortingByAPeriodTakesThatColumn(): void
    {
        $sort = ConsumptionSort::byPeriod(1);
        $rows = [
            $this->row('Bad', 1, ['100', '900']),
            $this->row('Wohnzimmer', 2, ['500', '10']),
        ];

        usort($rows, $sort->compare(...));

        // Die erste Periode entscheidet, nicht die letzte.
        self::assertSame('Wohnzimmer', $rows[0]->room?->getName());
    }

    public function testSortingByAPeriodPutsUnmeasuredRowsLast(): void
    {
        $sort = ConsumptionSort::byPeriod(1);
        $rows = [
            $this->row('Bad', 1, [null]),
            $this->row('Wohnzimmer', 2, ['500']),
        ];

        usort($rows, $sort->compare(...));

        self::assertSame('Wohnzimmer', $rows[0]->room?->getName());
    }

    public function testTheOtherColumnsOrderByTheirOwnValue(): void
    {
        $rows = [$this->row('Bad', 1, ['100', '110']), $this->row('Wohnzimmer', 2, ['313', '643'])];

        foreach ([ConsumptionColumn::Latest, ConsumptionColumn::Difference, ConsumptionColumn::Average] as $column) {
            $ordered = $rows;
            usort($ordered, ConsumptionSort::byColumn($column)->compare(...));

            self::assertSame('Wohnzimmer', $ordered[0]->room?->getName(), $column->value);
        }
    }

    /**
     * @param list<?string> $totals
     */
    private function row(string $name, int $position, array $totals): ConsumptionRow
    {
        $room = new Room($this->unit(), $name, $position);
        $cells = [];

        foreach ($totals as $index => $total) {
            $period = $this->period($index);
            $cells[] = null === $total
                ? ConsumptionCell::unmeasured($period)
                : new ConsumptionCell($period, Quantity::of($total), Quantity::of($total), [], false, false);
        }

        return new ConsumptionRow($room, $cells);
    }

    private function period(int $index): BillingPeriod
    {
        $start = (new \DateTimeImmutable('2023-12-01'))->modify(\sprintf('+%d years', $index));
        $period = new BillingPeriod($this->unit(), 'Abrechnung', $start, $start->modify('+1 year')->modify('-1 day'));

        $this->assignId($period, $index + 1);

        return $period;
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
