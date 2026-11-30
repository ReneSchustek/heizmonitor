<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ChainDefectKind;
use App\Enum\MeterKind;
use App\ValueObject\ChainDefect;
use App\ValueObject\ConsumptionCell;
use App\ValueObject\ConsumptionRow;
use App\ValueObject\Quantity;
use App\ValueObject\RoomBillingView;
use App\ValueObject\RoomDevices;
use PHPUnit\Framework\TestCase;

/**
 * Die Auskünfte, die der Abrechnungsteil eines Raums über sich selbst gibt.
 *
 * Auch der leere Fall ist eine Auskunft. Ein Raum ohne Erfassungsgerät und eine Periode
 * ohne Ablesung sagen etwas — sie aus der Liste zu nehmen ließe beides unbemerkt.
 */
final class RoomDevicesTest extends TestCase
{
    public function testARoomWithoutDevicesSaysSoAndIsNotUnassigned(): void
    {
        $entry = new RoomDevices($this->room(), [], []);

        self::assertTrue($entry->isEmpty());
        self::assertFalse($entry->isUnassigned());
        self::assertFalse($entry->hasDefects());
    }

    public function testTheBucketWithoutARoomKnowsItself(): void
    {
        $entry = new RoomDevices(null, [$this->device('9999')], []);

        self::assertTrue($entry->isUnassigned());
        self::assertFalse($entry->isEmpty());
    }

    public function testADefectIsReportedAsSuch(): void
    {
        $earlier = $this->device('11654649');
        $later = $this->device('21956341');
        $defect = new ChainDefect(
            ChainDefectKind::Gap,
            $this->room(),
            $earlier,
            $later,
            new \DateTimeImmutable('2025-05-13'),
            new \DateTimeImmutable('2025-05-20'),
            false,
        );

        self::assertTrue((new RoomDevices($this->room(), [$earlier, $later], [$defect]))->hasDefects());
    }

    public function testARoomWithoutAnyConsumptionSaysSo(): void
    {
        $view = new RoomBillingView(
            new RoomDevices($this->room(), [$this->device('11654649')], []),
            new ConsumptionRow($this->room(), [ConsumptionCell::unmeasured($this->period())]),
            30,
        );

        self::assertTrue($view->hasDevices());
        self::assertFalse($view->hasConsumption());
    }

    public function testARoomWithConsumptionSaysThatToo(): void
    {
        $cell = new ConsumptionCell($this->period(), Quantity::of('284'), Quantity::of('23.4'), [], false, false);
        $view = new RoomBillingView(
            new RoomDevices($this->room(), [$this->device('11654649')], []),
            new ConsumptionRow($this->room(), [$cell]),
            30,
        );

        self::assertTrue($view->hasConsumption());
    }

    private function device(string $number): MeterDevice
    {
        return new MeterDevice($this->unit(), $number, MeterKind::HeatCostAllocator);
    }

    private function period(): BillingPeriod
    {
        return new BillingPeriod(
            $this->unit(),
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
    }

    private function room(): Room
    {
        static $room = null;

        return $room ??= new Room($this->unit(), 'Bad');
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
