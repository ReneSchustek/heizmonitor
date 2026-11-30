<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\Capability;
use App\Enum\DeviceType;
use App\Enum\TemperatureSource;
use App\ValueObject\LiveReading;
use App\ValueObject\RoomLive;
use PHPUnit\Framework\TestCase;

/**
 * Die Raumtemperatur der Live-Ansicht kommt aus dem besten Rang, der gerade misst.
 *
 * Gemittelt über alle Geräte zöge eine Steckdose am Boden den Raum nach unten; die Ansicht
 * nennt außerdem, woher der Wert kommt.
 */
final class RoomLiveTest extends TestCase
{
    public function testTheRoomShowsTheSensorAndNotTheMeanOfAllDevices(): void
    {
        // Beispiel: Regler 21,5, Wandfühler 21,5, Steckdose 18,5. Gemittelt ergäbe das 20,5.
        $live = $this->live([
            [DeviceType::Thermostat, 21.5],
            [DeviceType::Sensor, 21.5],
            [DeviceType::Switchable, 18.5],
        ]);

        self::assertSame(21.5, $live->averageTemperature());
        self::assertSame(TemperatureSource::RoomSensor, $live->temperatureSource());
    }

    public function testWithoutASensorTheRegulatorIsNamedAsTheSource(): void
    {
        $live = $this->live([
            [DeviceType::Thermostat, 19.0],
            [DeviceType::Switchable, 18.5],
        ]);

        self::assertSame(19.0, $live->averageTemperature());
        self::assertSame(TemperatureSource::Regulator, $live->temperatureSource());
    }

    public function testAChosenRankOutweighsTheDeviceKind(): void
    {
        // Wer seine Steckdose als Raumfühler nutzt, stellt sie so ein.
        $live = $this->live([
            [DeviceType::Thermostat, 22.0],
            [DeviceType::Switchable, 20.0, TemperatureSource::RoomSensor],
        ]);

        self::assertSame(20.0, $live->averageTemperature());
    }

    /**
     * @param list<array{0: DeviceType, 1: float, 2?: TemperatureSource}> $devices
     */
    private function live(array $devices): RoomLive
    {
        $moment = new \DateTimeImmutable('2026-11-22 17:04:00');
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', $moment);
        $connection = new SmartHomeConnection($property, 'Box', 'fake', 'http://box.invalid');
        $readings = [];

        foreach ($devices as $index => $entry) {
            $device = new SmartHomeDevice($connection, 'ext-'.$index, 'Gerät '.$index);
            $device->setType($entry[0]);
            $device->setChosenTemperatureSource($entry[2] ?? null);
            $readings[] = new LiveReading($device, $moment, [Capability::TemperatureRead->value => $entry[1]]);
        }

        return new RoomLive(new Room(new Unit($property, 'Wohnung'), 'Arbeitszimmer', 1), $readings, $moment);
    }
}
