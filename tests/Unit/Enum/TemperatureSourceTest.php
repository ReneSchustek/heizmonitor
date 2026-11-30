<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\DeviceType;
use App\Enum\TemperatureSource;
use PHPUnit\Framework\TestCase;

/**
 * Der Rang eines Geräts für die Raumtemperatur: Vorgabe nach Geräteart, bester Rang zählt.
 */
final class TemperatureSourceTest extends TestCase
{
    public function testTheDeviceKindGivesTheDefault(): void
    {
        self::assertSame(TemperatureSource::RoomSensor, TemperatureSource::defaultFor(DeviceType::Sensor));
        self::assertSame(TemperatureSource::Regulator, TemperatureSource::defaultFor(DeviceType::Thermostat));
        self::assertSame(TemperatureSource::Other, TemperatureSource::defaultFor(DeviceType::Switchable));
    }

    public function testOnlyTheBestRankCountsAndIsAveragedWithinItself(): void
    {
        $values = TemperatureSource::bestOf([
            [TemperatureSource::Other, 18.5],
            [TemperatureSource::Regulator, 21.5],
            [TemperatureSource::RoomSensor, 20.5],
            [TemperatureSource::RoomSensor, 21.0],
        ]);

        self::assertSame([20.5, 21.0], $values);
    }

    public function testWithoutTheSensorTheRegulatorTakesOver(): void
    {
        self::assertSame([21.5], TemperatureSource::bestOf([
            [TemperatureSource::Other, 18.5],
            [TemperatureSource::Regulator, 21.5],
        ]));
    }

    public function testAnUnusedDeviceNeverCounts(): void
    {
        self::assertSame([], TemperatureSource::bestOf([[TemperatureSource::Unused, 18.5]]));
        self::assertNull(TemperatureSource::best([TemperatureSource::Unused]));
    }

    public function testTheRankInTheDatabaseFollowsTheSameDefault(): void
    {
        // Die Abfragen ordnen nach derselben Vorgabe wie der Code; ein Nachtrag an nur einer
        // Stelle fiele hier auf.
        $rank = TemperatureSource::rankOf('d');

        self::assertStringContainsString("WHEN 'sensor' THEN 1", $rank);
        self::assertStringContainsString("WHEN 'thermostat' THEN 2", $rank);
        self::assertStringContainsString('ELSE 3', $rank);
    }
}
