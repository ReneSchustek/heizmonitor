<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Enum\ValueOrigin;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Das Tauschprotokoll.
 *
 * Es hält fest, was aus den Zeiträumen allein nicht hervorgeht: dass das eine Gerät das
 * andere ersetzt hat. Die Zeiträume selbst rührt es nicht an — passen sie nicht zusammen,
 * meldet die Kettenprüfung den Widerspruch, statt ihn zu glätten.
 */
final class DeviceHistoryTest extends TestCase
{
    public function testTheRoomComesFromTheDevicesAndIsHeldAsAnEvent(): void
    {
        // Wo der Tausch stattgefunden hat, lässt sich später nicht ändern — die Zuordnung
        // eines Geräts zu einem Raum schon.
        $room = new Room($this->unit(), 'Bad');
        $removed = $this->device('11654649');
        $removed->setRoom($room);

        $change = new DeviceHistory($removed, $this->device('21956341'), new \DateTimeImmutable('2025-05-13'));

        self::assertSame($room, $change->getRoom());
    }

    public function testTheRoomOfTheInstalledDeviceCountsWhenTheRemovedOneHasNone(): void
    {
        $room = new Room($this->unit(), 'Bad');
        $installed = $this->device('21956341');
        $installed->setRoom($room);

        $change = new DeviceHistory($this->device('11654649'), $installed, new \DateTimeImmutable('2025-05-13'));

        self::assertSame($room, $change->getRoom());
    }

    public function testWithoutAnyAssignmentTheChangeHasNoRoom(): void
    {
        $change = $this->change();

        self::assertNull($change->getRoom());

        $change->setRoom(new Room($this->unit(), 'Bad'));
        self::assertNotNull($change->getRoom());
    }

    public function testTheChangeDayIsCutToADay(): void
    {
        $change = $this->change();
        $change->setChangedOn(new \DateTimeImmutable('2025-05-13 17:45'));

        self::assertSame('2025-05-13 00:00', $change->getChangedOn()->format('Y-m-d H:i'));
    }

    public function testTheTwoHandoverValuesStandSideBySide(): void
    {
        // Sie zu einer Zahl zusammenzuziehen nähme dem Prüfenden genau die Angabe, an der
        // sich ein falsch übertragener Stand zeigt.
        $change = $this->change();
        $change->setRemovedEndValue(Quantity::of('284'));
        $change->setInstalledStartValue(Quantity::of('0'));

        self::assertSame('284.000', $change->getRemovedEndValue()?->amount);
        self::assertSame('0.000', $change->getInstalledStartValue()?->amount);
    }

    public function testTheHandoverValuesMayStayEmpty(): void
    {
        $change = $this->change();

        self::assertNull($change->getRemovedEndValue());
        self::assertNull($change->getInstalledStartValue());
    }

    public function testTheDevicesStayWhereTheyAre(): void
    {
        // Das Protokoll setzt keine Zeiträume. Täte es das, gäbe es den Widerspruch nicht
        // mehr, auf den es ankommt.
        $removed = $this->device('11654649');
        $installed = $this->device('21956341');

        $change = new DeviceHistory($removed, $installed, new \DateTimeImmutable('2025-05-13'));

        self::assertSame($removed, $change->getRemovedDevice());
        self::assertSame($installed, $change->getInstalledDevice());
        self::assertNull($removed->getRemovedOn());
        self::assertNull($installed->getInstalledOn());
    }

    public function testTheOriginStartsAsManualAndTheNoteIsFree(): void
    {
        $change = $this->change();

        self::assertSame(ValueOrigin::Manual, $change->getOrigin());
        self::assertNull($change->getNote());

        $change->setOrigin(ValueOrigin::Imported);
        $change->setNote('Aus dem Tauschprotokoll des Abrechners.');

        self::assertSame(ValueOrigin::Imported, $change->getOrigin());
        self::assertSame('Aus dem Tauschprotokoll des Abrechners.', $change->getNote());
        self::assertNull($change->getSource());
    }

    private function change(): DeviceHistory
    {
        return new DeviceHistory($this->device('11654649'), $this->device('21956341'), new \DateTimeImmutable('2025-05-13'));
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
