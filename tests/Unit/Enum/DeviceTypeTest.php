<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\Capability;
use App\Enum\DeviceType;
use PHPUnit\Framework\TestCase;

/**
 * Der Typ eines Geräts.
 *
 * Er wird aus den Fähigkeiten abgeleitet und nicht aus dem Modellnamen: Ein Modellname
 * ändert sich mit jeder Baureihe, und eine Liste davon wäre nach dem dritten Gerät veraltet.
 */
final class DeviceTypeTest extends TestCase
{
    public function testWhatCanSetATemperatureIsARegulator(): void
    {
        $type = DeviceType::fromCapabilities([Capability::TemperatureRead, Capability::TemperatureWrite]);

        self::assertSame(DeviceType::Thermostat, $type);
    }

    public function testWhatCanSwitchIsASwitch(): void
    {
        self::assertSame(DeviceType::Switchable, DeviceType::fromCapabilities([Capability::SwitchWrite]));
    }

    public function testWhatCountsConsumptionIsAMeter(): void
    {
        self::assertSame(DeviceType::Meter, DeviceType::fromCapabilities([Capability::EnergyRead]));
    }

    public function testWhatOnlyReportsIsASensor(): void
    {
        self::assertSame(DeviceType::Sensor, DeviceType::fromCapabilities([Capability::TemperatureRead]));
    }

    public function testWithoutAnyCapabilityItStaysUndetermined(): void
    {
        // Angeboten wird ein solches Gerät trotzdem — mit dem Hinweis, dass die Anwendung
        // damit nichts anfangen kann.
        self::assertSame(DeviceType::Other, DeviceType::fromCapabilities([]));
    }

    public function testARegulatorThatCanAlsoSwitchStaysARegulator(): void
    {
        // Die Reihenfolge der Regel entscheidet: Das Heizen ist der Zweck, das Schalten
        // eine Zugabe.
        $type = DeviceType::fromCapabilities([Capability::SwitchWrite, Capability::TemperatureWrite]);

        self::assertSame(DeviceType::Thermostat, $type);
    }

    public function testEveryTypeHasItsOwnLabel(): void
    {
        $labels = array_map(static fn (DeviceType $type): string => $type->label(), DeviceType::cases());

        self::assertSame($labels, array_unique($labels));
        self::assertSame('device.type.thermostat', DeviceType::Thermostat->label());
    }
}
