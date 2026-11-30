<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\DeviceState;
use App\Enum\DeviceType;
use App\ValueObject\DeviceFilter;
use PHPUnit\Framework\TestCase;

/**
 * Die Auswahl der Geräteliste.
 *
 * Sie kommt aus der Adresse und wird deshalb gegen alles geprüft, was dort stehen kann —
 * auch gegen Unsinn. Ein erfundener Typ darf keine Ausnahme werfen, sondern schlicht nicht
 * filtern.
 */
final class DeviceFilterTest extends TestCase
{
    public function testAnEmptyAddressFiltersNothing(): void
    {
        $filter = DeviceFilter::fromQuery([]);

        self::assertFalse($filter->isActive());
        self::assertTrue($filter->matches($this->device()));
    }

    public function testAnInventedValueIsIgnoredInsteadOfThrowing(): void
    {
        $filter = DeviceFilter::fromQuery(['typ' => 'raumschiff', 'zustand' => 'egal', 'verbindung' => 'abc']);

        self::assertFalse($filter->isActive());
    }

    public function testItFiltersByType(): void
    {
        $device = $this->device();
        $device->setType(DeviceType::Thermostat);

        self::assertTrue(DeviceFilter::fromQuery(['typ' => 'thermostat'])->matches($device));
        self::assertFalse(DeviceFilter::fromQuery(['typ' => 'meter'])->matches($device));
    }

    public function testItFiltersByState(): void
    {
        $device = $this->device();
        $device->notReported();

        self::assertTrue(DeviceFilter::fromQuery(['zustand' => DeviceState::Missing->value])->matches($device));
        self::assertFalse(DeviceFilter::fromQuery(['zustand' => DeviceState::Present->value])->matches($device));
    }

    public function testTheSearchLooksAtNameAndModel(): void
    {
        $device = $this->device();
        $device->setModel('Attrappe Thermostat');

        self::assertTrue(DeviceFilter::fromQuery(['search' => 'wohn'])->matches($device));
        self::assertTrue(DeviceFilter::fromQuery(['search' => 'attrappe'])->matches($device));
        self::assertFalse(DeviceFilter::fromQuery(['search' => 'keller'])->matches($device));
    }

    public function testDevicesWithoutARoomAreTheirOwnSelection(): void
    {
        // Der Fall, den man sucht, wenn man aufräumen will. Zwischen den zugeordneten
        // Geräten geht er unter.
        $device = $this->device();

        self::assertTrue(DeviceFilter::fromQuery(['raum' => DeviceFilter::WITHOUT_ROOM])->matches($device));
        self::assertTrue(DeviceFilter::fromQuery(['raum' => DeviceFilter::WITHOUT_ROOM])->isActive());
    }

    public function testAssignedDevicesAreNotAmongTheUnassigned(): void
    {
        $device = $this->device();
        $device->setRoom($this->room());

        self::assertFalse(DeviceFilter::fromQuery(['raum' => DeviceFilter::WITHOUT_ROOM])->matches($device));
    }

    public function testApplyKeepsOnlyWhatMatches(): void
    {
        $thermostat = $this->device();
        $thermostat->setType(DeviceType::Thermostat);

        $meter = $this->device('Zähler');
        $meter->setType(DeviceType::Meter);

        $kept = DeviceFilter::fromQuery(['typ' => 'meter'])->apply([$thermostat, $meter]);

        self::assertSame([$meter], $kept);
    }

    private function device(string $name = 'Wohnzimmer'): SmartHomeDevice
    {
        return new SmartHomeDevice($this->connection(), 'fake-1', $name);
    }

    private function connection(): SmartHomeConnection
    {
        return new SmartHomeConnection($this->property(), 'Anlage', 'fake', 'http://anlage.example');
    }

    private function room(): Room
    {
        return new Room(new Unit($this->property(), 'Wohnung'), 'Bad', 0);
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
    }
}
