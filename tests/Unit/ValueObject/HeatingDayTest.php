<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\HeatingInterval;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\DetectionStage;
use App\ValueObject\DetectedInterval;
use App\ValueObject\HeatingDay;
use PHPUnit\Framework\TestCase;

/**
 * Ein Tag Heizbetrieb in einem Raum.
 *
 * Gezählt wird der Anteil am Tag. Ein Intervall über Mitternacht gehört beiden Tagen
 * anteilig; wer die ganze Dauer beiden zuschlüge, käme auf mehr Heizzeit, als der Tag
 * Stunden hat.
 */
final class HeatingDayTest extends TestCase
{
    private const string DAY = '2026-03-10';

    public function testTheTotalIsTheSumOfTheIntervals(): void
    {
        $day = $this->day([
            $this->interval('08:00', '08:30'),
            $this->interval('12:00', '12:45'),
        ]);

        // Dreißig und fünfundvierzig Minuten.
        self::assertSame(75 * 60, $day->seconds());
        self::assertFalse($day->isEmpty());
    }

    public function testDevicesHeatingAtTheSameTimeCountOnce(): void
    {
        // Zwei Thermostate im selben Raum, eine Stunde davon gleichzeitig, dazu ein drittes
        // Intervall ganz innerhalb des ersten.
        $day = $this->day([
            $this->interval('08:00', '10:00'),
            $this->interval('08:30', '09:00'),
            $this->interval('09:00', '11:00'),
            $this->interval('14:00', '14:30'),
        ]);

        self::assertSame((3 * 60 + 30) * 60, $day->seconds());
    }

    public function testAnIntervalOverMidnightCountsOnlyItsShare(): void
    {
        $day = $this->day([$this->interval('23:40', '00:30', nextDay: true)]);

        // Zwanzig Minuten gehören zu diesem Tag, dreißig zum nächsten.
        self::assertSame(20 * 60, $day->seconds());
        self::assertSame(1420, $day->bars()[0]->offset);
        self::assertSame(20, $day->bars()[0]->length);
    }

    public function testARunningIntervalReachesUntilNowAndNotUntilMidnight(): void
    {
        $day = $this->day([$this->interval('08:00', null)], now: '09:00');

        // Bis jetzt, nicht bis Mitternacht: Alles andere behauptete Heizzeit, die noch
        // nicht stattgefunden hat.
        self::assertSame(3600, $day->seconds());
        self::assertSame(60, $day->bars()[0]->length);
    }

    public function testAVeryShortIntervalStaysVisible(): void
    {
        $day = $this->day([$this->interval('08:00', '08:00')]);

        // Ein Balken ohne Breite wäre unsichtbar.
        self::assertSame(1, $day->bars()[0]->length);
    }

    public function testOnTheLongDayOfTheClockChangeALateIntervalKeepsItsWidth(): void
    {
        // Am 25.10.2026 hat der Tag 25 Stunden. Die Zeitleiste bleibt 1440 breit; ohne
        // Umrechnung schrumpfte ein Intervall am späten Abend auf einen Strich.
        $from = $this->moment('2026-10-25', '00:00');
        $interval = new HeatingInterval($this->device(), $this->room(), new DetectedInterval(
            $this->moment('2026-10-25', '22:00'),
            $this->moment('2026-10-25', '23:00'),
            DetectionStage::Valve,
        ), 'v1');

        $bars = (new HeatingDay($this->room(), $from, $from->modify('+1 day'), $this->moment('2026-10-26', '08:00'), [$interval]))->bars();

        // 23 von 25 Stunden liegen davor, eine von 25 ist das Intervall.
        self::assertSame((int) round(23 * 60 * 1440 / 1500), $bars[0]->offset);
        self::assertSame((int) round(60 * 1440 / 1500), $bars[0]->length);
    }

    public function testAnInterruptedIntervalIsReported(): void
    {
        $day = $this->day([$this->interval('08:00', '08:30', interrupted: true)]);

        self::assertTrue($day->hasInterruption());
    }

    public function testADayWithoutIntervalsIsEmpty(): void
    {
        $day = $this->day([]);

        self::assertTrue($day->isEmpty());
        self::assertSame(0, $day->seconds());
        self::assertSame([], $day->bars());
        self::assertFalse($day->hasInterruption());
    }

    /**
     * @param list<HeatingInterval> $intervals
     */
    private function day(array $intervals, string $now = '23:00'): HeatingDay
    {
        $from = $this->moment(self::DAY, '00:00');

        return new HeatingDay($this->room(), $from, $from->modify('+1 day'), $this->moment(self::DAY, $now), $intervals);
    }

    private function interval(string $start, ?string $end, bool $nextDay = false, bool $interrupted = false): HeatingInterval
    {
        $endedAt = null === $end
            ? null
            : $this->moment($nextDay ? '2026-03-11' : self::DAY, $end);

        return new HeatingInterval(
            $this->device(),
            $this->room(),
            new DetectedInterval(
                $this->moment(self::DAY, $start),
                $endedAt,
                DetectionStage::Valve,
                interrupted: $interrupted,
            ),
            'v1',
        );
    }

    private function moment(string $day, string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' '.$time.':00', new \DateTimeZone('Europe/Berlin'));
    }

    private function room(): Room
    {
        return new Room(new Unit($this->property(), 'Wohnung'), 'Bad', 1);
    }

    private function device(): SmartHomeDevice
    {
        return new SmartHomeDevice(
            new SmartHomeConnection($this->property(), 'Anlage', 'fake', 'http://anlage.example'),
            'fake-1',
            'Thermostat',
        );
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
    }
}
