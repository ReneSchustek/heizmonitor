<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\MeterDevice;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Enum\ValueOrigin;
use PHPUnit\Framework\TestCase;

/**
 * Das Erfassungsgerät.
 *
 * Der Zeitraum ist halboffen: `[Einbau, Ausbau)`. Was das für die Abfolge zweier Geräte
 * bedeutet, prüft `DeviceChainTest` am Wechsel am selben Tag. Hier steht, dass die Angaben
 * so abgelegt werden, wie die Regel sie braucht, insbesondere ohne Uhrzeit.
 */
final class MeterDeviceTest extends TestCase
{
    public function testTheTimeOfDayIsCutOffSoAComparisonStaysADayComparison(): void
    {
        $device = $this->device('1');
        $device->setInstalledOn(new \DateTimeImmutable('2024-12-01 17:45'));
        $device->setRemovedOn(new \DateTimeImmutable('2025-05-13 06:30'));

        self::assertSame('2024-12-01 00:00', $device->getInstalledOn()?->format('Y-m-d H:i'));
        self::assertSame('2025-05-13 00:00', $device->getRemovedOn()?->format('Y-m-d H:i'));
    }

    public function testBothEndsMayStayOpen(): void
    {
        // Ohne Einbaudatum gilt das Gerät als seit jeher eingebaut, ohne Ausbaudatum als
        // weiterhin in Betrieb. Ein erfundenes Datum wäre die schlechtere Auskunft.
        $device = $this->device('1');

        self::assertNull($device->getInstalledOn());
        self::assertNull($device->getRemovedOn());
    }

    public function testARoomCanBeAssignedAndReleasedWithoutLosingTheDevice(): void
    {
        $device = $this->device('1');
        self::assertFalse($device->hasRoom());

        $device->setRoom(new Room($this->unit(), 'Bad'));
        self::assertTrue($device->hasRoom());

        $device->setRoom(null);
        self::assertFalse($device->hasRoom());
        self::assertSame('1', $device->getNumber());
    }

    public function testTheDeviceBelongsToTheUnitAndItsProperty(): void
    {
        $device = $this->device('1');

        self::assertSame($this->unit(), $device->getUnit());
        self::assertSame($this->unit()->getProperty(), $device->getProperty());
    }

    public function testTheKindDecidesTheUnitAndTheAllocatorHasNone(): void
    {
        // Einem Heizkostenverteiler eine Einheit anzuhängen behauptete eine physikalische
        // Menge, die er nicht liefert.
        self::assertNull(MeterKind::HeatCostAllocator->unit());
        self::assertSame('m³', MeterKind::HotWaterMeter->unit());
        self::assertSame('kWh', MeterKind::HeatMeter->unit());
        self::assertTrue(MeterKind::ColdWaterMeter->isWater());
        self::assertFalse(MeterKind::HeatMeter->isWater());
    }

    public function testTheOriginStartsAsManual(): void
    {
        self::assertSame(ValueOrigin::Manual, $this->device('1')->getOrigin());
    }

    public function testTheMasterDataCanBeCorrected(): void
    {
        $device = $this->device('1');
        $device->setNumber('11654649');
        $device->setKind(MeterKind::HotWaterMeter);
        $device->setLabel('Bad');
        $device->setRadiatorOutput('1500.00');
        $device->setRatingFactor('1.2345');
        $device->setNote('Von Hand berichtigt.');
        $device->setOrigin(ValueOrigin::Imported);

        self::assertSame('11654649', $device->getNumber());
        self::assertSame(MeterKind::HotWaterMeter, $device->getKind());
        self::assertSame('Bad', $device->getLabel());
        self::assertSame('1500.00', $device->getRadiatorOutput());
        // Vier Stellen, weil der Abrechner ihn so ausweist — gerundet wäre er ein anderer.
        self::assertSame('1.2345', $device->getRatingFactor());
        self::assertSame('Von Hand berichtigt.', $device->getNote());
        self::assertSame(ValueOrigin::Imported, $device->getOrigin());
    }

    private function device(string $number): MeterDevice
    {
        return new MeterDevice($this->unit(), $number, MeterKind::HeatCostAllocator);
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
