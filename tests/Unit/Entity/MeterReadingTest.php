<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Enum\ValueOrigin;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Die Ablesung.
 *
 * Der ausgewiesene Verbrauch bleibt, was er ist. Wo die Differenz aus Anfangs- und
 * Endstand nicht dazu passt, ist das ein Befund für die Abrechnungsprüfung — und kein
 * Anlass, die Zahl zu ersetzen, gegen die geprüft werden soll.
 */
final class MeterReadingTest extends TestCase
{
    public function testTheUnitComesFromTheDeviceAndNotFromTheReading(): void
    {
        $allocator = $this->reading(MeterKind::HeatCostAllocator, '412');
        $water = $this->reading(MeterKind::HotWaterMeter, '8.375');

        self::assertNull($allocator->getConsumption()->unit);
        self::assertSame('m³', $water->getConsumption()->unit);
    }

    public function testTheDifferenceIsOnlyThereWhereBothReadingsAre(): void
    {
        $reading = $this->reading(MeterKind::HotWaterMeter, '8.375');
        self::assertNull($reading->difference());

        $reading->setStartValue(Quantity::of('120.000'));
        self::assertNull($reading->difference());

        $reading->setEndValue(Quantity::of('128.375'));
        self::assertSame('8.375', $reading->difference()?->amount);
    }

    public function testAMatchingRangeIsNoContradiction(): void
    {
        $reading = $this->reading(MeterKind::HotWaterMeter, '8.375');
        $reading->setStartValue(Quantity::of('120'));
        $reading->setEndValue(Quantity::of('128.375'));

        self::assertFalse($reading->contradictsRange());
    }

    public function testARangeThatDoesNotMatchIsReportedAndNotCorrected(): void
    {
        $reading = $this->reading(MeterKind::HotWaterMeter, '8.375');
        $reading->setStartValue(Quantity::of('120'));
        $reading->setEndValue(Quantity::of('130'));

        self::assertTrue($reading->contradictsRange());
        // Der ausgewiesene Wert bleibt stehen: Gegen ihn wird geprüft.
        self::assertSame('8.375', $reading->getConsumption()->amount);
        self::assertSame('10.000', $reading->difference()?->amount);
    }

    public function testWithoutARangeThereIsNothingToContradict(): void
    {
        // Ein Heizkostenverteiler weist nur die Einheiten der Periode aus, Anfangs- und
        // Endstand fehlen. Ohne beide gibt es nichts zu vergleichen.
        self::assertFalse($this->reading(MeterKind::HeatCostAllocator, '412')->contradictsRange());
    }

    public function testTheRoomComesFromTheDevice(): void
    {
        $reading = $this->reading(MeterKind::HeatCostAllocator, '412');

        self::assertNull($reading->getRoom());
    }

    public function testTheMarksStartOffAndAreSetDeliberately(): void
    {
        $reading = $this->reading(MeterKind::HeatCostAllocator, '412');

        self::assertFalse($reading->isEstimated());
        self::assertFalse($reading->hasTenantChange());

        $reading->setEstimated(true);
        $reading->setTenantChange(true);

        self::assertTrue($reading->isEstimated());
        self::assertTrue($reading->hasTenantChange());
    }

    public function testTheConsumptionAndTheNoteCanBeCorrected(): void
    {
        $reading = $this->reading(MeterKind::HeatCostAllocator, '412');
        $reading->setConsumption(Quantity::of('284'));
        $reading->setNote('Von Hand nach der Abrechnung berichtigt.');
        $reading->setOrigin(ValueOrigin::Manual);

        self::assertSame('284.000', $reading->getConsumption()->amount);
        self::assertSame('Von Hand nach der Abrechnung berichtigt.', $reading->getNote());
        self::assertSame(ValueOrigin::Manual, $reading->getOrigin());
        self::assertNull($reading->getSource());
    }

    public function testTheReadingKnowsItsDeviceAndItsPeriod(): void
    {
        $reading = $this->reading(MeterKind::HeatCostAllocator, '412');

        self::assertSame('11654649', $reading->getDevice()->getNumber());
        self::assertSame('Abrechnung 2024/2025', $reading->getPeriod()->getName());
    }

    private function reading(MeterKind $kind, string $consumption): MeterReading
    {
        $unit = $this->unit();
        $device = new MeterDevice($unit, '11654649', $kind);
        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );

        return new MeterReading($device, $period, Quantity::of($consumption, $kind->unit()));
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
