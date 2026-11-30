<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\HeatingInterval;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\ChartResolution;
use App\Enum\DetectionStage;
use App\Enum\PeriodPreset;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\DetectedInterval;
use App\ValueObject\RoomChart;
use PHPUnit\Framework\TestCase;

/**
 * Der Verlauf eines Raums — und was sein Hintergrund aussagt.
 *
 * Bei Tageswerten ist der Anteil des Tages die Auskunft und nicht das Ob. Über fünfzehn
 * Wintertage wäre jedes Band über die volle Höhe ein durchgehender Block: Er verdeckt die
 * Linien darunter und sagt nichts, was die Linien nicht schon sagen.
 */
final class RoomChartTest extends TestCase
{
    public function testWithMeasuredPointsTheBandStandsOverTheFullHeight(): void
    {
        // Bei Messpunkten ist die Frage, ob zu dieser Minute geheizt wurde.
        $chart = $this->chart(ChartResolution::Raw, [$this->interval('2026-01-15 06:00', '2026-01-15 12:00')], '2026-01-15', 1);
        $bands = $chart->bars(new \DateTimeImmutable('2026-01-16 00:00', new \DateTimeZone('UTC')));

        self::assertCount(1, $bands);
        self::assertSame(0.0, $bands[0]->y);
        self::assertSame(100.0, $bands[0]->height);
        self::assertNull($bands[0]->share);
    }

    public function testWithDailyValuesTheBandCarriesTheShareOfItsDay(): void
    {
        $chart = $this->chart(ChartResolution::Daily, [$this->interval('2026-01-15 06:00', '2026-01-15 12:00')], '2026-01-15', 10);
        $bands = $chart->bars(new \DateTimeImmutable('2026-01-25 00:00', new \DateTimeZone('UTC')));

        self::assertCount(1, $bands);
        self::assertSame(0.25, $bands[0]->share);
        self::assertSame(25.0, $bands[0]->height);
        self::assertSame(75.0, $bands[0]->y);
    }

    public function testIntervalsOfTheSameDayAreCountedTogether(): void
    {
        $chart = $this->chart(ChartResolution::Daily, [
            $this->interval('2026-01-15 06:00', '2026-01-15 12:00'),
            $this->interval('2026-01-15 18:00', '2026-01-16 00:00'),
        ], '2026-01-15', 10);

        $bands = $chart->bars(new \DateTimeImmutable('2026-01-25 00:00', new \DateTimeZone('UTC')));

        self::assertCount(1, $bands);
        self::assertSame(0.5, $bands[0]->share);
    }

    public function testAnIntervalOverMidnightIsSplitBetweenItsDays(): void
    {
        // Es dem Starttag ganz zuzuschlagen ergäbe einen Tag mit mehr Heizstunden, als er
        // Stunden hat.
        $chart = $this->chart(ChartResolution::Daily, [$this->interval('2026-01-15 18:00', '2026-01-16 06:00')], '2026-01-15', 10);
        $bands = $chart->bars(new \DateTimeImmutable('2026-01-25 00:00', new \DateTimeZone('UTC')));

        self::assertCount(2, $bands);
        self::assertSame(0.25, $bands[0]->share);
        self::assertSame(0.25, $bands[1]->share);
    }

    /**
     * @param list<HeatingInterval> $intervals
     */
    private function chart(ChartResolution $resolution, array $intervals, string $from, int $days): RoomChart
    {
        $start = new \DateTimeImmutable($from.' 00:00', new \DateTimeZone('UTC'));

        return new RoomChart(
            new AnalysisPeriod(PeriodPreset::Today, $start, $start->modify(\sprintf('+%d days', $days))),
            $resolution,
            [],
            $intervals,
        );
    }

    private function interval(string $from, string $until): HeatingInterval
    {
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
        $device = new SmartHomeDevice(
            new SmartHomeConnection($property, 'Anlage', 'fake', 'http://anlage.example'),
            'fake-1',
            'Thermostat',
        );

        $detected = new DetectedInterval(
            new \DateTimeImmutable($from, new \DateTimeZone('UTC')),
            new \DateTimeImmutable($until, new \DateTimeZone('UTC')),
            DetectionStage::Reported,
        );

        return new HeatingInterval($device, new Room(new Unit($property, 'Wohnung'), 'Wohnzimmer', 1), $detected, 'v1');
    }
}
