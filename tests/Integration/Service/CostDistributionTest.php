<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\CostKind;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\RoomRepository;
use App\Service\CostDistribution;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\CostSplit;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Aufteilung der Kosten auf die Räume.
 *
 * Aus Verbrauchseinheiten allein folgt kein Betrag. Ohne die erforderlichen Daten wird nicht
 * gerechnet; fehlt eine Angabe, wird nicht geschätzt, sondern gesagt, welche fehlt.
 *
 * Zwei Bezugsgrößen, weil es zwei Kostenarten gibt. Verbrauchskosten folgen den
 * abgelesenen Einheiten, Grundkosten der Wohnfläche.
 */
final class CostDistributionTest extends KernelTestCase
{
    use CreatesStructure;

    private Unit $unitEntity;

    private BillingPeriod $period;

    /** @var array<string, Room> */
    private array $rooms = [];

    public function testEachKindFollowsItsOwnBasis(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $split = $this->split();

        // Verbrauch 600 zu 400 von 1000 Einheiten, Fläche 30 zu 20 von 50 Quadratmetern.
        self::assertTrue($split->isAvailable());
        self::assertSame('360.00', $split->rooms[0]->consumptionCosts->amount);
        self::assertSame('240.00', $split->rooms[0]->baseCosts->amount);
        self::assertSame('600.00', $split->rooms[0]->total()->amount);
        self::assertSame('240.00', $split->rooms[1]->consumptionCosts->amount);
        self::assertSame('160.00', $split->rooms[1]->baseCosts->amount);
    }

    public function testTheCalculationIsLaidOpen(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $split = $this->split();

        self::assertSame('1000.000', $split->totalUnits?->amount);
        self::assertSame('50.00', $split->totalArea);
        self::assertSame(600, $split->rooms[0]->unitsPermille);
        self::assertSame(600, $split->rooms[0]->areaPermille);
        self::assertSame('600.000', $split->rooms[0]->units?->amount);
        self::assertSame('30.00', $split->rooms[0]->area);
    }

    public function testTheRoundingDifferenceIsNamedAndNotHidden(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '0.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '100.00');

        // 600 und 400 Tausendstel von 100,00 € sind 60,00 und 40,00 — hier geht es auf.
        self::assertTrue($this->split()->roundingDifference()?->isZero());
    }

    public function testWithoutCostsThereIsNothingToDistribute(): void
    {
        $this->prepare();

        self::assertSame('cost.split_refused.no_costs', $this->split()->refusal);
    }

    public function testAnUnclassifiedPositionStopsTheDistribution(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Sonstiges', CostKind::Other, '25.00');

        self::assertSame('cost.split_refused.unclassified_costs', $this->split()->refusal);
    }

    public function testAMissingDistributionKeyStopsIt(): void
    {
        $this->prepare();
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00', null);

        self::assertSame('cost.split_refused.no_distribution_key', $this->split()->refusal);
    }

    public function testTwoCurrenciesAreNotConverted(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00', '70/30', 'CHF');

        self::assertSame('cost.split_refused.mixed_currency', $this->split()->refusal);
    }

    public function testWithoutReadingsConsumptionCostsCannotBeDistributed(): void
    {
        $this->prepare(withReadings: false);
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        self::assertSame('cost.split_refused.no_consumption', $this->split()->refusal);
    }

    public function testAMissingRoomAreaIsNamedByTheRoom(): void
    {
        // Nicht „irgendwas fehlt", sondern welcher Raum — sonst sucht der Benutzer.
        $this->prepare(withAreas: false);
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $split = $this->split();

        self::assertSame('cost.split_refused.missing_area', $split->refusal);
        self::assertSame(['Wohnzimmer', 'Bad'], $split->missingRooms);
    }

    public function testRoomsWithoutAnyAreaStopTheBaseCosts(): void
    {
        // Alle Räume tragen null Quadratmeter: Es gibt eine Angabe, aber keine
        // Bezugsgröße — und durch null wird nicht geteilt.
        $this->prepare();
        $this->rooms['Wohnzimmer']->setArea('0.00');
        $this->rooms['Bad']->setArea('0.00');
        $this->service(RoomRepository::class)->save($this->rooms['Wohnzimmer']);
        $this->service(RoomRepository::class)->save($this->rooms['Bad']);
        $this->cost('Grundkosten', CostKind::Base, '400.00');

        self::assertSame('cost.split_refused.no_area', $this->split()->refusal);
    }

    public function testWithoutBaseCostsNoAreaIsNeeded(): void
    {
        // Was nicht verteilt wird, braucht keine Bezugsgröße.
        $this->prepare(withAreas: false);
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $split = $this->split();

        self::assertTrue($split->isAvailable());
        self::assertSame('360.00', $split->rooms[0]->consumptionCosts->amount);
        self::assertSame('0.00', $split->rooms[0]->baseCosts->amount);
    }

    public function testARoomWithoutAReadingGetsNoConsumptionShare(): void
    {
        // Und keine Null-Einheiten, die behaupteten, dort sei nicht geheizt worden.
        $this->prepare();
        $this->rooms['Abstellkammer'] = $this->createRoom($this->unitEntity, 'Abstellkammer');
        $this->rooms['Abstellkammer']->setArea('10.00');
        $this->service(RoomRepository::class)->save($this->rooms['Abstellkammer']);
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $split = $this->split();
        $chamber = $split->rooms[2];

        self::assertSame('Abstellkammer', $chamber->room->getName());
        self::assertNull($chamber->units);
        self::assertSame('0.00', $chamber->consumptionCosts->amount);
    }

    public function testWaterIsNoBasisForTheHeatingDistribution(): void
    {
        // Kubikmeter und Verbrauchseinheiten sind zwei Größen.
        $this->prepare();
        $water = $this->device('W-1', $this->rooms['Bad'], MeterKind::HotWaterMeter);
        $this->reading($water, '8.375');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        self::assertSame('1000.000', $this->split()->totalUnits?->amount);
    }

    /**
     * Zwei Räume: 600 und 400 Einheiten, 30 und 20 Quadratmeter.
     */
    private function prepare(bool $withReadings = true, bool $withAreas = true): void
    {
        self::bootKernel();
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->period = $this->createPeriod();

        foreach (['Wohnzimmer' => ['600', '30.00'], 'Bad' => ['400', '20.00']] as $name => [$units, $area]) {
            $room = $this->createRoom($this->unitEntity, $name);

            if ($withAreas) {
                $room->setArea($area);
                $this->service(RoomRepository::class)->save($room);
            }

            if ($withReadings) {
                $this->reading($this->device('HKV-'.$name, $room), $units);
            }

            $this->rooms[$name] = $room;
        }
    }

    private function split(): CostSplit
    {
        return $this->service(CostDistribution::class)->forPeriod($this->period);
    }

    private function cost(string $name, CostKind $kind, string $amount, ?string $key = '70/30', string $currency = 'EUR'): Cost
    {
        $category = new CostCategory($this->unitEntity->getProperty(), $name, $kind);
        $category->setDistributionKey($key);
        $this->service(CostCategoryRepository::class)->save($category);

        $cost = new Cost($this->period, $category, $name, Money::of($amount, $currency));
        $this->service(CostRepository::class)->save($cost);

        return $cost;
    }

    private function reading(MeterDevice $device, string $consumption): MeterReading
    {
        $reading = new MeterReading($device, $this->period, Quantity::of($consumption, $device->getKind()->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function device(string $number, Room $room, MeterKind $kind = MeterKind::HeatCostAllocator): MeterDevice
    {
        $device = new MeterDevice($this->unitEntity, $number, $kind);
        $device->setRoom($room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function createPeriod(): BillingPeriod
    {
        $period = new BillingPeriod(
            $this->unitEntity,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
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
