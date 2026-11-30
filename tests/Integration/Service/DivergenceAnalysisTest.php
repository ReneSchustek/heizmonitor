<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\DailyStatistic;
use App\Entity\HeatingInterval;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\ComparisonRefusal;
use App\Enum\DetectionStage;
use App\Enum\DivergenceVerdict;
use App\Enum\MeterKind;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\BillingPeriodRepository;
use App\Repository\HeatingIntervalRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\DivergenceAnalysis;
use App\Service\SettingService;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\DetectedInterval;
use App\ValueObject\Quantity;
use App\ValueObject\RoomDivergence;
use App\ValueObject\StatisticValues;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Gegenüberstellung von eigener Messung und fremder Abrechnung.
 *
 * Das Leitbeispiel gegen die Datenbank: Heizaktivität +8 %, abgerechneter Verbrauch +105 %,
 * Befund „deutlich abweichend". Daneben die Fälle, in denen die Anwendung keinen Vergleich
 * anbietet.
 */
final class DivergenceAnalysisTest extends KernelTestCase
{
    use CreatesStructure;

    public function testTheExampleFromTheOriginalDescription(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);
        $divergence = $this->divergenceOf($room);

        self::assertTrue($divergence->isComparable());
        self::assertEqualsWithDelta(8.0, (float) $divergence->activityChange()->percent(), 0.5);
        self::assertEqualsWithDelta(105.0, (float) $divergence->consumptionChange()->percent(), 0.5);
        self::assertEqualsWithDelta(97.0, (float) $divergence->divergence(), 1.0);
        self::assertSame(DivergenceVerdict::Pronounced, $divergence->verdict);
    }

    public function testTwoSeriesThatMoveTogetherAreUnremarkable(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '338']);

        self::assertSame(DivergenceVerdict::Unremarkable, $this->divergenceOf($room)->verdict);
    }

    public function testAModerateGapIsNoticeable(): void
    {
        self::bootKernel();
        // Heizaktivität +8 %, Verbrauch +42 %: 34 Prozentpunkte Abstand.
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '444.46']);

        self::assertSame(DivergenceVerdict::Noticeable, $this->divergenceOf($room)->verdict);
    }

    public function testTheThresholdsAreSettings(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        self::assertSame(DivergenceVerdict::Pronounced, $this->divergenceOf($room)->verdict);

        // Was auffällig ist, hängt am Haus und nicht am Programm.
        $this->service(SettingService::class)->set('comparison.divergence_pronounced', '200', null);

        self::assertSame(DivergenceVerdict::Noticeable, $this->divergenceOf($room)->verdict);
    }

    public function testTooLittleCoverageOffersNoComparison(): void
    {
        // Eine Prozentzahl aus einer halben Messung sieht genauso überzeugend aus wie eine
        // belastbare — deshalb gibt es hier keine.
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], coverageDays: 100);
        $divergence = $this->divergenceOf($room);

        self::assertFalse($divergence->isComparable());
        self::assertSame(ComparisonRefusal::LowCoverage, $divergence->refusal);
        self::assertNull($divergence->verdict);
    }

    public function testTheCoverageThresholdIsASetting(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], coverageDays: 100);

        self::assertSame(ComparisonRefusal::LowCoverage, $this->divergenceOf($room)->refusal);

        $this->service(SettingService::class)->set('comparison.minimum_coverage', '20', null);

        self::assertTrue($this->divergenceOf($room)->isComparable());
    }

    public function testWithoutAPreviousPeriodThereIsNoComparison(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [432.0], consumption: ['641.65']);
        self::assertSame(ComparisonRefusal::NoPreviousPeriod, $this->divergenceOf($room)->refusal);
    }

    public function testWithoutAReadingThereIsNoComparison(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', null]);

        self::assertSame(ComparisonRefusal::NoConsumption, $this->divergenceOf($room)->refusal);
    }

    public function testWithoutOwnMeasurementsThereIsNoComparison(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], coverageDays: 0);

        self::assertSame(ComparisonRefusal::NoActivity, $this->divergenceOf($room)->refusal);
    }

    public function testAComparisonWithAnEstimateIsOfferedAndMarked(): void
    {
        // Wer den Vergleich wegen einer Schätzung unterdrückte, verlöre die Auskunft; er wird
        // angeboten und als geschätzt gekennzeichnet.
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], estimated: true);
        $divergence = $this->divergenceOf($room);

        self::assertTrue($divergence->isComparable());
        self::assertTrue($divergence->isEstimated());
    }

    public function testTheActivityCarriesCoverageValveAndAlgorithm(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);
        $divergence = $this->divergenceOf($room);

        self::assertEqualsWithDelta(432.0, $divergence->activity->hours(), 0.1);
        self::assertGreaterThan(0.8, $divergence->activity->coverage());
        self::assertEqualsWithDelta(60.0, (float) $divergence->activity->valveAverage, 0.1);
        self::assertSame(['v1'], $divergence->activity->algorithms);
        self::assertFalse($divergence->activity->isMixed());
    }

    public function testAMixedAlgorithmIsMarked(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], secondAlgorithm: true);

        self::assertTrue($this->divergenceOf($room)->activity->isMixed());
    }

    public function testTheReportCarriesBothPeriodsAndTheCoverageThreshold(): void
    {
        self::bootKernel();
        $room = $this->preparedRoom(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);
        $report = $this->service(DivergenceAnalysis::class)->forPeriod($this->periods[1]);

        self::assertSame($this->periods[1]->getId(), $report->period->getId());
        self::assertSame($this->periods[0]->getId(), $report->previous?->getId());
        self::assertSame(80, $report->minimumCoverage);
        self::assertCount(1, $report->comparable());
        self::assertCount(1, $report->pronounced());
        self::assertSame([], $report->refused());
        self::assertTrue($report->hasComparisons());
        self::assertSame($room->getId(), $report->rooms[0]->room()->getId());
    }

    /** @var list<BillingPeriod> */
    private array $periods = [];

    private Room $room;

    /**
     * Ein Raum mit eigener Messung und Abrechnung über ein oder zwei Perioden.
     *
     * @param list<float>   $activityHours die Heizstunden je Periode, älteste zuerst
     * @param list<?string> $consumption   die abgerechneten Einheiten je Periode
     */
    private function preparedRoom(
        array $activityHours,
        array $consumption,
        ?int $coverageDays = null,
        bool $estimated = false,
        bool $secondAlgorithm = false,
    ): Room {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $this->room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->smartDevice($property);
        $meter = $this->meter($unit, '11654649');
        $this->periods = [];

        foreach ($activityHours as $index => $hours) {
            $period = $this->period($unit, $index);
            $this->periods[] = $period;

            $this->writeActivity($device, $period, $hours, $coverageDays, $secondAlgorithm && $index > 0);

            if (null !== ($consumption[$index] ?? null)) {
                $this->reading($meter, $period, (string) $consumption[$index], $estimated && $index > 0);
            }
        }

        $this->service(EntityManagerInterface::class)->flush();

        return $this->room;
    }

    /**
     * Heizintervalle und Tageskennzahlen einer Periode.
     *
     * Die Tageskennzahlen sind die Grundlage der Abdeckung: Sie sagen, für wie viele Tage
     * überhaupt Messwerte vorliegen. Ohne sie wäre jede Heizdauer eine Jahreskennzahl.
     */
    private function writeActivity(SmartHomeDevice $device, BillingPeriod $period, float $hours, ?int $coverageDays, bool $secondAlgorithm): void
    {
        $days = $coverageDays ?? $period->days();
        $statistics = [];
        $day = $period->getStartsOn();

        for ($index = 0; $index < $days; ++$index) {
            $statistics[] = new DailyStatistic(
                $day->modify(\sprintf('+%d days', $index)),
                new StatisticValues(288, '21.00', '20.00', '22.00', '21.00', '21.00'),
                'v1',
                new \DateTimeImmutable('2026-09-04'),
                null,
                $this->room,
            );
        }

        foreach ($statistics as $statistic) {
            $this->service(EntityManagerInterface::class)->persist($statistic);
        }

        // Ein einziges langes Intervall: Die Summe zählt, nicht ihre Aufteilung.
        $start = $period->getStartsOn()->setTime(0, 0);
        $intervals = [new HeatingInterval(
            $device,
            $this->room,
            new DetectedInterval(
                $start,
                $start->modify(\sprintf('+%d seconds', (int) round($hours * 3600))),
                DetectionStage::Valve,
                valveAverage: 60.0,
            ),
            'v1',
        )];

        if ($secondAlgorithm) {
            // Eine zweite Fassung der Erkennung im selben Zeitraum: Der Vergleich ist dann
            // uneinheitlich abgeleitet und sagt das.
            $later = $start->modify('+200 days');
            $intervals[] = new HeatingInterval(
                $device,
                $this->room,
                new DetectedInterval($later, $later->modify('+1 hour'), DetectionStage::Valve, valveAverage: 60.0),
                'v2',
            );
        }

        $this->service(HeatingIntervalRepository::class)->saveAll($intervals);
    }

    private function reading(MeterDevice $meter, BillingPeriod $period, string $total, bool $estimated): MeterReading
    {
        $reading = new MeterReading($meter, $period, Quantity::of($total));
        $reading->setEstimated($estimated);
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function meter(Unit $unit, string $number): MeterDevice
    {
        $device = new MeterDevice($unit, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($this->room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function smartDevice(Property $property): SmartHomeDevice
    {
        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $this->room, new \DateTimeImmutable('2020-01-01'));

        return $device;
    }

    private function period(Unit $unit, int $index): BillingPeriod
    {
        $start = (new \DateTimeImmutable('2023-12-01'))->modify(\sprintf('+%d years', $index));
        $period = new BillingPeriod(
            $unit,
            \sprintf('Abrechnung %d/%d', 2023 + $index, 2024 + $index),
            $start,
            $start->modify('+1 year')->modify('-1 day'),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    /**
     * Die Gegenüberstellung des vorbereiteten Raums in der jüngsten Periode.
     *
     * Sie kommt immer zustande: Der Raum ist angelegt, und die Analyse führt jeden Raum der
     * Einheit — gegebenenfalls mit dem Grund, warum kein Vergleich möglich ist.
     */
    private function divergenceOf(Room $room): RoomDivergence
    {
        $report = $this->service(DivergenceAnalysis::class)->forPeriod($this->periods[\count($this->periods) - 1]);

        foreach ($report->rooms as $divergence) {
            if ($divergence->room()->getId() === $room->getId()) {
                return $divergence;
            }
        }

        self::fail('Der vorbereitete Raum fehlt im Bericht.');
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
