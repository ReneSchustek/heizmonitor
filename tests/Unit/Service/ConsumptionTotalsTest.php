<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Service\ConsumptionTotals;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Die Summenbildung über Gerätewechsel.
 *
 * Der Gerätewechsel ist der Grund für diese Klasse. Gerät 11654649 hängt im Bad bis zum
 * 13.05.2025, danach Gerät 21956341 am selben Ort, und der Jahresverbrauch des Bades ist die
 * Summe beider. Wer nur das aktuelle liest, sieht die halbe Wahrheit und schließt daraus
 * auf einen Rückgang, den es nicht gab.
 */
final class ConsumptionTotalsTest extends TestCase
{
    public function testTwoDevicesInOneRoomAndOnePeriodAddUp(): void
    {
        $room = $this->room('Bad', 0);
        $period = $this->period();

        $totals = (new ConsumptionTotals())->perRoom([
            $this->reading($this->device('11654649', $room), $period, '284'),
            $this->reading($this->device('21956341', $room), $period, '138'),
        ]);

        self::assertCount(1, $totals);
        self::assertSame('422.000', $totals[0]->total->amount);
        self::assertTrue($totals[0]->spansSeveralDevices());
        self::assertSame($room, $totals[0]->room);
    }

    public function testTwoRadiatorsInOneRoomAddUpJustTheSame(): void
    {
        // Zwei gleichzeitig aktive Geräte sind kein Wechsel und trotzdem eine Summe.
        $room = $this->room('Wohnzimmer', 0);
        $period = $this->period();

        $totals = (new ConsumptionTotals())->perRoom([
            $this->reading($this->device('1', $room), $period, '120.5'),
            $this->reading($this->device('2', $room), $period, '79.5'),
        ]);

        self::assertCount(1, $totals);
        self::assertSame('200.000', $totals[0]->total->amount);
    }

    public function testWaterAndHeatingStayApart(): void
    {
        // Verbrauchseinheiten und Kubikmeter in eine Zahl zu ziehen ergäbe eine Größe ohne
        // Bedeutung.
        $room = $this->room('Bad', 0);
        $period = $this->period();

        $totals = (new ConsumptionTotals())->perRoom([
            $this->reading($this->device('11654649', $room), $period, '284'),
            $this->reading($this->device('W-1', $room, MeterKind::HotWaterMeter), $period, '8.375'),
        ]);

        self::assertCount(2, $totals);
        self::assertSame(MeterKind::HeatCostAllocator, $totals[0]->kind);
        self::assertSame('284.000', $totals[0]->total->amount);
        self::assertNull($totals[0]->total->unit);
        self::assertSame(MeterKind::HotWaterMeter, $totals[1]->kind);
        self::assertSame('8.375', $totals[1]->total->amount);
        self::assertSame('m³', $totals[1]->total->unit);
    }

    public function testAnEstimateCarriesIntoTheSum(): void
    {
        // Eine Summe, in die ein Schätzwert eingegangen ist, ist eine geschätzte Summe. Das
        // Kennzeichen an der Einzelablesung stehen zu lassen und in der Summe fallen zu
        // lassen wäre die stillere Art, es zu unterschlagen.
        $room = $this->room('Bad', 0);
        $period = $this->period();
        $estimated = $this->reading($this->device('21956341', $room), $period, '138');
        $estimated->setEstimated(true);

        $totals = (new ConsumptionTotals())->perRoom([
            $this->reading($this->device('11654649', $room), $period, '284'),
            $estimated,
        ]);

        self::assertTrue($totals[0]->isEstimated());
    }

    public function testDevicesWithoutARoomAreKeptAndListedLast(): void
    {
        $period = $this->period();
        $unassigned = $this->reading($this->device('9999'), $period, '42');

        $totals = (new ConsumptionTotals())->perRoom([
            $unassigned,
            $this->reading($this->device('11654649', $this->room('Bad', 0)), $period, '284'),
        ]);

        self::assertCount(2, $totals);
        self::assertFalse($totals[0]->isUnassigned());
        self::assertTrue($totals[1]->isUnassigned());
        self::assertSame('42.000', $totals[1]->total->amount);
    }

    public function testRoomsKeepTheirChosenOrder(): void
    {
        $period = $this->period();
        $later = $this->room('Bad', 2);
        $earlier = $this->room('Wohnzimmer', 1);

        $totals = (new ConsumptionTotals())->perRoom([
            $this->reading($this->device('a', $later), $period, '1'),
            $this->reading($this->device('b', $earlier), $period, '2'),
        ]);

        self::assertSame($earlier, $totals[0]->room);
        self::assertSame($later, $totals[1]->room);
    }

    public function testNothingInNothingOut(): void
    {
        self::assertSame([], (new ConsumptionTotals())->perRoom([]));
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption): MeterReading
    {
        return new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
    }

    private function device(string $number, ?Room $room = null, MeterKind $kind = MeterKind::HeatCostAllocator): MeterDevice
    {
        $device = new MeterDevice($this->unit(), $number, $kind);
        $device->setRoom($room);

        return $device;
    }

    /**
     * Ein Raum mit Kennung — die Summenbildung bündelt danach, und ohne Kennung fielen zwei
     * verschiedene Räume in denselben Topf.
     */
    private function room(string $name, int $position): Room
    {
        $room = new Room($this->unit(), $name, $position);
        $this->assignId($room, crc32($name));

        return $room;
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

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }

    /**
     * Setzt die Kennung, die sonst die Datenbank vergibt. Diese Klasse soll ohne sie
     * prüfbar bleiben — an ihr hängt die Regel, auf die sich jede Verbrauchszahl stützt.
     */
    private function assignId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
