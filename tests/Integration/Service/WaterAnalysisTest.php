<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Service\WaterAnalysis;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\Quantity;
use App\ValueObject\WaterOverview;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Wasserauswertung.
 *
 * Wasser wird getrennt geführt und mit nichts verrechnet. Es hat eine eigene Einheit,
 * einen eigenen Preis und eine eigene Abrechnung; in einer Wärmekennzahl hat es nichts zu
 * suchen — und keine Wärmekennzahl geht hier ein.
 */
final class WaterAnalysisTest extends KernelTestCase
{
    use CreatesStructure;

    private Unit $unitEntity;

    private Room $room;

    public function testWarmAndColdStayApart(): void
    {
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device('W-1', MeterKind::HotWaterMeter), $period, '18.500');
        $this->reading($this->device('K-1', MeterKind::ColdWaterMeter), $period, '42.300');

        $overview = $this->overview();

        self::assertCount(1, $overview->hot);
        self::assertCount(1, $overview->cold);
        self::assertSame('18.500', $overview->hot[0]->total->amount);
        self::assertSame('42.300', $overview->cold[0]->total->amount);
    }

    public function testTwoMetersOfOneKindAddUp(): void
    {
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device('K-1', MeterKind::ColdWaterMeter), $period, '42.300');
        $this->reading($this->device('K-2', MeterKind::ColdWaterMeter), $period, '7.700');

        $overview = $this->overview();

        self::assertSame('50.000', $overview->cold[0]->total->amount);
        self::assertSame(2, $overview->cold[0]->devices());
    }

    public function testThePeriodsAreOrderedInTimeDirection(): void
    {
        $this->prepare();
        $device = $this->device('K-1', MeterKind::ColdWaterMeter);
        $this->reading($device, $this->period('2024/25', '2024-12-01', '2025-11-30'), '42.300');
        $this->reading($device, $this->period('2023/24', '2023-12-01', '2024-11-30'), '38.900');

        $overview = $this->overview();

        self::assertSame('38.900', $overview->cold[0]->total->amount);
        self::assertSame('42.300', $overview->latestCold()?->total->amount);
        self::assertSame('38.900', $overview->previousCold()?->total->amount);
    }

    public function testTheHeatCostAllocatorDoesNotAppearHere(): void
    {
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device('HKV-1', MeterKind::HeatCostAllocator), $period, '643');

        self::assertTrue($this->overview()->isEmpty());
    }

    public function testADecliningMeterIsReported(): void
    {
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $reading = $this->reading($this->device('K-1', MeterKind::ColdWaterMeter), $period, '42.300');
        $reading->setStartValue(Quantity::of('1200', 'm³'));
        $reading->setEndValue(Quantity::of('42.300', 'm³'));
        $this->service(MeterReadingRepository::class)->save($reading);

        self::assertTrue($this->overview()->hasDecliningReading());
    }

    public function testAnEstimateCarriesIntoTheSum(): void
    {
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $reading = $this->reading($this->device('K-1', MeterKind::ColdWaterMeter), $period, '42.300');
        $reading->setEstimated(true);
        $this->service(MeterReadingRepository::class)->save($reading);

        self::assertTrue($this->overview()->cold[0]->estimated);
    }

    public function testWithoutWaterMetersThePageHasNothingToShow(): void
    {
        $this->prepare();

        $overview = $this->overview();

        self::assertTrue($overview->isEmpty());
        self::assertNull($overview->latestHot());
        self::assertNull($overview->previousHot());
        self::assertFalse($overview->hasDecliningReading());
    }

    private function prepare(): void
    {
        self::bootKernel();
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->room = $this->createRoom($this->unitEntity, 'Bad');
    }

    private function overview(): WaterOverview
    {
        return $this->service(WaterAnalysis::class)->forUnit($this->unitEntity);
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function device(string $number, MeterKind $kind): MeterDevice
    {
        $device = new MeterDevice($this->unitEntity, $number, $kind);
        $device->setRoom($this->room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function period(string $name, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($this->unitEntity, 'Abrechnung '.$name, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
