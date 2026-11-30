<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\ScheduleEntry;
use App\Enum\DayPattern;
use App\Service\ScheduleWeek;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Wochenansicht eines Plans.
 */
#[CoversClass(ScheduleWeek::class)]
final class ScheduleWeekTest extends TestCase
{
    public function testAPatternStandsInEveryColumnItCovers(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Woche');
        $schedule->addEntry(new ScheduleEntry(DayPattern::WorkDays, '06:00', 21.0));
        $schedule->addEntry(new ScheduleEntry(DayPattern::Weekend, '08:00', 21.0));

        $week = (new ScheduleWeek())->of($schedule);

        // „Mo–Fr um 6 Uhr" steht fünfmal in der Woche und bleibt eine Zeile im Plan.
        self::assertCount(1, $week[1]);
        self::assertCount(1, $week[5]);
        self::assertCount(1, $week[6]);
        self::assertCount(1, $week[7]);
        self::assertSame('06:00', $week[3][0]->getTime());
        self::assertSame('08:00', $week[7][0]->getTime());
    }

    public function testTheDayIsSortedByTime(): void
    {
        $schedule = new HeatingSchedule($this->property(), 'Tag');
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '22:00', 17.0));
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '06:00', 21.0));

        $week = (new ScheduleWeek())->of($schedule);

        self::assertSame(['06:00', '22:00'], array_map(static fn ($entry): string => $entry->getTime(), $week[1]));
    }

    public function testEveryWeekdayIsPresentEvenWithoutAPoint(): void
    {
        $week = (new ScheduleWeek())->of(new HeatingSchedule($this->property(), 'Leer'));

        self::assertSame([1, 2, 3, 4, 5, 6, 7], array_keys($week));
        self::assertSame([], $week[4]);
    }

    public function testTheHourMarksStayReadableOnASmallScreen(): void
    {
        // Ein Raster aus 24 Linien ist auf einem Telefon nicht mehr lesbar.
        self::assertSame([0, 3, 6, 9, 12, 15, 18, 21], (new ScheduleWeek())->hours());
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
    }
}
