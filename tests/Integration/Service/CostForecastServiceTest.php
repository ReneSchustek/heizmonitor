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
use App\Enum\ConsumptionColumn;
use App\Enum\CostKind;
use App\Enum\ForecastConfidence;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Service\ConsumptionComparison;
use App\Service\CostForecastService;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\ConsumptionTable;
use App\ValueObject\CostForecast;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastRange;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Kostenprognose.
 *
 * Sie entfällt, sobald die Kostenstruktur der Vorperiode unvollständig ist. Ein Betrag auf
 * halber Grundlage sieht genauso überzeugend aus wie ein belastbarer und landet in einem
 * Gespräch mit dem Abrechner.
 *
 * Grundkosten werden nicht hochgerechnet. Sie fallen an, ob geheizt wird oder nicht.
 */
final class CostForecastServiceTest extends KernelTestCase
{
    use CreatesStructure;

    private Unit $unitEntity;

    private Room $room;

    private MeterDevice $device;

    private BillingPeriod $previous;

    private BillingPeriod $running;

    public function testOnlyTheConsumptionShareIsCarriedForward(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        // Die Vorperiode kostete 400 fest und 600 nach Verbrauch bei 730 Einheiten.
        // Erwartet werden 1460 Einheiten, also das Doppelte: 400 plus 1200.
        $forecast = $this->forecastFor('1460');

        self::assertTrue($forecast->isAvailable());
        self::assertSame('1600.00', $forecast->lowest?->amount);
        self::assertSame('400.00', $forecast->baseCosts?->amount);
        self::assertSame('600.00', $forecast->previousConsumptionCosts?->amount);
    }

    public function testTheSpanOfTheConsumptionCarriesIntoTheCosts(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $forecast = $this->forecastFor('730', '1460');

        self::assertTrue($forecast->spans());
        self::assertSame('1000.00', $forecast->lowest?->amount);
        self::assertSame('1600.00', $forecast->highest?->amount);
    }

    public function testWithoutAConsumptionForecastThereIsNoCostForecast(): void
    {
        $this->prepare();

        $forecast = $this->service(CostForecastService::class)->forPeriod(
            $this->running,
            new ForecastRange(null, []),
            $this->table(),
        );

        self::assertSame('forecast.cost_refused.no_consumption_forecast', $forecast->refusal);
    }

    public function testWithoutAPreviousPeriodThereIsNoCostStructure(): void
    {
        self::bootKernel();
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->room = $this->createRoom($this->unitEntity, 'Wohnzimmer');
        $this->device = $this->createDevice();
        $this->running = $this->period('2024', '2024-01-01', '2024-04-09');

        self::assertSame('forecast.cost_refused.no_previous_period', $this->forecastFor('1460')->refusal);
    }

    public function testWithoutCostsNothingIsCarriedForward(): void
    {
        $this->prepare();

        self::assertSame('forecast.cost_refused.no_costs', $this->forecastFor('1460')->refusal);
    }

    public function testAMissingBaseShareStopsTheForecast(): void
    {
        $this->prepare();
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        self::assertSame('forecast.cost_refused.no_base_costs', $this->forecastFor('1460')->refusal);
    }

    public function testAMissingConsumptionShareStopsItJustTheSame(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');

        self::assertSame('forecast.cost_refused.no_consumption_costs', $this->forecastFor('1460')->refusal);
    }

    public function testAPositionWithoutAClassificationStopsTheForecast(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');
        $this->cost('Sonstiges', CostKind::Other, '25.00');

        self::assertSame('forecast.cost_refused.unclassified_costs', $this->forecastFor('1460')->refusal);
    }

    public function testAMissingDistributionKeyStopsTheForecast(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00', null);

        self::assertSame('forecast.cost_refused.no_distribution_key', $this->forecastFor('1460')->refusal);
    }

    public function testTwoCurrenciesAreNotConverted(): void
    {
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00', '70/30', 'CHF');

        self::assertSame('forecast.cost_refused.mixed_currency', $this->forecastFor('1460')->refusal);
    }

    public function testWithoutAnAccountedConsumptionThereIsNoRatio(): void
    {
        $this->prepare(false);
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        self::assertSame('forecast.cost_refused.no_previous_consumption', $this->forecastFor('1460')->refusal);
    }

    private function prepare(bool $withPreviousReading = true): void
    {
        self::bootKernel();
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->room = $this->createRoom($this->unitEntity, 'Wohnzimmer');
        $this->device = $this->createDevice();

        $this->previous = $this->period('2023', '2023-01-01', '2023-12-31');
        $this->running = $this->period('2024', '2024-01-01', '2024-04-09');

        if ($withPreviousReading) {
            $this->reading($this->previous, '730');
        }
    }

    private function forecastFor(string ...$values): CostForecast
    {
        $forecasts = array_map(
            static fn (string $value): Forecast => new Forecast(
                'linear',
                Quantity::of($value),
                ForecastConfidence::Fair,
                1,
                'forecast.basis.linear',
            ),
            $values,
        );

        return $this->service(CostForecastService::class)->forPeriod(
            $this->running,
            new ForecastRange(null, array_values($forecasts)),
            $this->table(),
        );
    }

    private function table(): ConsumptionTable
    {
        return $this->service(ConsumptionComparison::class)
            ->forUnit($this->unitEntity, ConsumptionSort::byColumn(ConsumptionColumn::Room));
    }

    private function cost(string $name, CostKind $kind, string $amount, ?string $key = '70/30', string $currency = 'EUR'): Cost
    {
        $category = new CostCategory($this->unitEntity->getProperty(), $name, $kind);
        $category->setDistributionKey($key);
        $this->service(CostCategoryRepository::class)->save($category);

        $cost = new Cost($this->previous, $category, $name, Money::of($amount, $currency));
        $this->service(CostRepository::class)->save($cost);

        return $cost;
    }

    private function reading(BillingPeriod $period, string $consumption): MeterReading
    {
        $reading = new MeterReading($this->device, $period, Quantity::of($consumption, MeterKind::HeatCostAllocator->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function createDevice(): MeterDevice
    {
        $device = new MeterDevice($this->unitEntity, '11654649', MeterKind::HeatCostAllocator);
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
