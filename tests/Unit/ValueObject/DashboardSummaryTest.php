<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ChartResolution;
use App\Enum\OutlierKind;
use App\Enum\PeriodPreset;
use App\Tests\Support\AssignsIds;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\Change;
use App\ValueObject\DashboardSummary;
use App\ValueObject\Outlier;
use App\ValueObject\RoomCourse;
use PHPUnit\Framework\TestCase;

/**
 * Die Reihenfolge der Kacheln.
 *
 * Wer selbst geordnet hat, will es so. Die Anwendung schiebt ihm dann keinen Ausreißer
 * nach vorn — eine Reihenfolge, die sich hinter dem Rücken ändert, ist keine.
 *
 * Ein Raum, den die Reihenfolge nicht kennt, steht hinten und fehlt nicht. Das ist der
 * Fall, der leise schiefgeht: Niemand vermisst, was er nicht sieht.
 */
final class DashboardSummaryTest extends TestCase
{
    use AssignsIds;

    public function testWithoutAChosenOrderTheConspicuousRoomComesFirst(): void
    {
        $rooms = $this->rooms(['Wohnzimmer', 'Bad', 'Küche']);
        $this->giveIds($rooms, [1, 2, 3]);

        $summary = new DashboardSummary(
            $this->period(),
            outliers: [new Outlier($rooms[2], OutlierKind::Temperature, 12.0, 21.0, 6.0, new Change(null, 12.0))],
            courses: $this->courses($rooms),
        );

        self::assertSame(
            ['Küche', 'Wohnzimmer', 'Bad'],
            array_map(static fn (RoomCourse $course): string => $course->room->getName(), $summary->orderedCourses()),
        );
    }

    public function testAChosenOrderDecides(): void
    {
        $rooms = $this->rooms(['Wohnzimmer', 'Bad', 'Küche']);
        $this->giveIds($rooms, [1, 2, 3]);

        $summary = new DashboardSummary(
            $this->period(),
            courses: $this->courses($rooms),
            roomOrder: [3, 1, 2],
        );

        self::assertSame(
            ['Küche', 'Wohnzimmer', 'Bad'],
            array_map(static fn (RoomCourse $course): string => $course->room->getName(), $summary->orderedCourses()),
        );
    }

    public function testARoomTheOrderDoesNotKnowStandsAtTheEnd(): void
    {
        $rooms = $this->rooms(['Wohnzimmer', 'Bad', 'Flur']);
        $this->giveIds($rooms, [1, 2, 9]);

        $summary = new DashboardSummary(
            $this->period(),
            courses: $this->courses($rooms),
            // Der Flur wurde angelegt, nachdem jemand geordnet hat.
            roomOrder: [2, 1],
        );

        self::assertSame(
            ['Bad', 'Wohnzimmer', 'Flur'],
            array_map(static fn (RoomCourse $course): string => $course->room->getName(), $summary->orderedCourses()),
        );
    }

    public function testARoomThatIsGoneDoesNotLeaveAHole(): void
    {
        $rooms = $this->rooms(['Wohnzimmer', 'Bad']);
        $this->giveIds($rooms, [1, 2]);

        $summary = new DashboardSummary(
            $this->period(),
            courses: $this->courses($rooms),
            // Die 7 gibt es nicht mehr.
            roomOrder: [7, 2, 1],
        );

        self::assertSame(
            ['Bad', 'Wohnzimmer'],
            array_map(static fn (RoomCourse $course): string => $course->room->getName(), $summary->orderedCourses()),
        );
    }

    /**
     * @param list<Room> $rooms
     *
     * @return list<RoomCourse>
     */
    private function courses(array $rooms): array
    {
        return array_map(
            static fn (Room $room): RoomCourse => new RoomCourse($room, ChartResolution::Hourly),
            $rooms,
        );
    }

    /**
     * @param list<string> $names
     *
     * @return list<Room>
     */
    private function rooms(array $names): array
    {
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
        $unit = new Unit($property, 'Wohnung');

        return array_map(static fn (string $name): Room => new Room($unit, $name), $names);
    }

    /**
     * Die Kennung entsteht sonst erst in der Datenbank; hier wird sie gesetzt, weil die
     * Reihenfolge über sie läuft.
     *
     * @param list<Room> $rooms
     * @param list<int>  $ids
     */
    private function giveIds(array $rooms, array $ids): void
    {
        foreach ($rooms as $index => $room) {
            $this->assignId($room, $ids[$index]);
        }
    }

    private function period(): AnalysisPeriod
    {
        $from = new \DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('Europe/Berlin'));

        return new AnalysisPeriod(PeriodPreset::Last7Days, $from, $from->modify('+7 days'));
    }
}
