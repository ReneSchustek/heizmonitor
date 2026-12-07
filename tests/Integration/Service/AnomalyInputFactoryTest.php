<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\HeatingInterval;
use App\Entity\Measurement;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\BillingField;
use App\Enum\Capability;
use App\Enum\DetectionStage;
use App\Enum\MeasurementMetric;
use App\Enum\MeterKind;
use App\Repository\BillingDocumentRepository;
use App\Repository\BillingPeriodRepository;
use App\Repository\HeatingIntervalRepository;
use App\Repository\MeasurementRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\AnomalyInputFactory;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\AnomalyBilling;
use App\ValueObject\DetectedInterval;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die eine Abfragerunde, die alle Regeln versorgt.
 *
 * Jede Regel mit eigenen Abfragen ergäbe eine Runde zur Datenbank je Regel, und das alle
 * fünf Minuten.
 *
 * Der schnelle Lauf holt nur, was er braucht. Eine Verbrauchsänderung ändert sich nicht
 * in fünf Minuten; die Abrechnungsdaten dafür so oft zu holen wäre Last ohne Erkenntnis.
 *
 * Ohne Kontakt keine Aussage über ein Fenster. Der Unterschied zwischen „zu" und
 * „unbekannt" trägt die Regel über das offene Fenster.
 */
final class AnomalyInputFactoryTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    private Unit $unitEntity;

    private Room $room;

    private SmartHomeDevice $device;

    public function testTheQuickRunLeavesTheBillingDataAside(): void
    {
        $this->prepare();

        $input = $this->factory()->for($this->property, true);

        self::assertSame([], $input->billings);
        self::assertSame($this->property, $input->property);
    }

    public function testAReportedOpenWindowIsCarriedAlong(): void
    {
        $this->prepare();
        $this->window(1.0);

        $input = $this->factory()->for($this->property, true);

        self::assertTrue($input->knowsWindow($this->device));
        self::assertTrue($input->isWindowOpen($this->device));
    }

    public function testAClosedWindowIsSomethingElseThanNoContact(): void
    {
        $this->prepare();
        $this->window(0.0);

        $input = $this->factory()->for($this->property, true);

        self::assertTrue($input->knowsWindow($this->device));
        self::assertFalse($input->isWindowOpen($this->device));
    }

    public function testWithoutAWindowContactTheStateStaysUnknown(): void
    {
        $this->prepare();

        $input = $this->factory()->for($this->property, true);

        self::assertFalse($input->knowsWindow($this->device));
    }

    public function testTheIntervalsAndTheOwnMeanComeAlong(): void
    {
        $this->prepare();
        $this->interval('-3 hours', '-150 minutes');
        $this->interval('-2 hours', '-90 minutes');

        $input = $this->factory()->for($this->property, true);

        self::assertCount(2, $input->intervalsOf((int) $this->room->getId()));
        // Zwei Intervalle zu je dreißig Minuten: das eigene Mittel dieses Raums.
        self::assertEqualsWithDelta(30.0, $input->meanMinutes[(int) $this->room->getId()] ?? 0.0, 0.01);
    }

    public function testTheFullRunBringsTheBillingAlong(): void
    {
        $this->prepare();
        $period = $this->periodWithReadings();

        $input = $this->factory()->for($this->property);

        self::assertCount(1, $input->billings);
        self::assertSame($period->getId(), $input->billings[0]->period->getId());
        self::assertArrayHasKey((int) $this->room->getId(), $input->billings[0]->consumptionChange);
        self::assertSame($this->room->getId(), $input->roomOf((int) $this->room->getId())?->getId());
    }

    public function testEveryUnitIsLookedAtWithItsLatestPeriod(): void
    {
        $this->prepare();
        $this->periodWithReadings();
        $other = new BillingPeriod(
            $this->createUnit($this->property, 'Dachwohnung'),
            'Abrechnung 2022',
            new \DateTimeImmutable('2022-01-01'),
            new \DateTimeImmutable('2022-12-31'),
        );
        $this->service(BillingPeriodRepository::class)->save($other);

        $input = $this->factory()->for($this->property);

        self::assertSame(
            ['Abrechnung 2024/2025', 'Abrechnung 2022'],
            array_map(static fn (AnomalyBilling $billing): string => $billing->period->getName(), $input->billings),
        );
    }

    public function testAMeterNumberWithoutADeviceIsNamed(): void
    {
        $this->prepare();
        $period = $this->periodWithReadings();
        $this->documentWith($period, '999999999');

        $input = $this->factory()->for($this->property);

        self::assertCount(1, $input->billings);
        self::assertSame(['999999999'], $input->billings[0]->unknownDevices);
    }

    public function testAKnownMeterNumberIsNotNamed(): void
    {
        $this->prepare();
        $period = $this->periodWithReadings();
        $this->documentWith($period, '123456789');

        $input = $this->factory()->for($this->property);

        self::assertCount(1, $input->billings);
        self::assertSame([], $input->billings[0]->unknownDevices);
    }

    public function testALeadingZeroOfAMeterNumberSurvives(): void
    {
        // Eine Gerätenummer besteht aus Ziffern und ist trotzdem keine Zahl: Aus „0123" dürfen
        // nicht 123 werden, sonst passt sie zu keinem erfassten Gerät mehr.
        $this->prepare();
        $period = $this->periodWithReadings();
        $this->documentWith($period, '0123456789');

        $input = $this->factory()->for($this->property);

        self::assertCount(1, $input->billings);
        self::assertSame(['0123456789'], $input->billings[0]->unknownDevices);
    }

    private function prepare(): void
    {
        $this->property = $this->createProperty('Haus');
        $this->unitEntity = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($this->unitEntity, 'Bad');

        $connection = new SmartHomeConnection($this->property, 'Anlage', 'fake', 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $this->device = new SmartHomeDevice($connection, 'ext-1', 'Thermostat Bad');
        $this->device->setRoom($this->room);
        $this->device->addCapability(Capability::WindowRead);
        $this->device->reportedAt($this->now());
        $this->service(SmartHomeDeviceRepository::class)->save($this->device);
    }

    private function window(float $value): void
    {
        $measurement = new Measurement(
            $this->device,
            $this->now()->modify('-2 minutes'),
            MeasurementMetric::Window,
            $value,
        );
        $this->service(MeasurementRepository::class)->saveAll([$measurement]);
    }

    private function interval(string $from, string $until): void
    {
        $interval = new HeatingInterval(
            $this->device,
            $this->room,
            new DetectedInterval(
                $this->now()->modify($from),
                $this->now()->modify($until),
                DetectionStage::Valve,
            ),
            'v1',
        );
        $this->service(HeatingIntervalRepository::class)->saveAll([$interval]);
    }

    /**
     * Zwei Perioden mit Ablesungen — sonst gibt es keine Veränderungsrate.
     */
    private function periodWithReadings(): BillingPeriod
    {
        $periods = $this->service(BillingPeriodRepository::class);
        $meter = new MeterDevice($this->unitEntity, '123456789', MeterKind::HeatCostAllocator);
        $meter->setRoom($this->room);
        $this->service(MeterDeviceRepository::class)->save($meter);

        $earlier = new BillingPeriod(
            $this->unitEntity,
            'Abrechnung 2023/2024',
            new \DateTimeImmutable('2023-12-01'),
            new \DateTimeImmutable('2024-11-30'),
        );
        $periods->save($earlier);

        $recent = new BillingPeriod(
            $this->unitEntity,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $periods->save($recent);

        $this->reading($meter, $earlier, '200.000');
        $this->reading($meter, $recent, '400.000');

        return $recent;
    }

    private function reading(MeterDevice $meter, BillingPeriod $period, string $amount): void
    {
        $reading = new MeterReading($meter, $period, Quantity::of($amount, MeterKind::HeatCostAllocator->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);
    }

    private function documentWith(BillingPeriod $period, string $number): void
    {
        $document = new BillingDocument(
            $this->unitEntity,
            'abrechnung.pdf',
            str_repeat('c', 64),
            1024,
            $this->now(),
        );
        $document->setPeriod($period);

        $value = BillingDocumentValue::detected($document, BillingField::DeviceNumber, 0, 1, $number, $number);
        $value->confirm();
        $document->addValue($value);

        $this->service(BillingDocumentRepository::class)->save($document);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function factory(): AnomalyInputFactory
    {
        return $this->service(AnomalyInputFactory::class);
    }
}
