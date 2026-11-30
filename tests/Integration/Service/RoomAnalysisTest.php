<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Enum\MetricSource;
use App\Enum\PeriodPreset;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\MeasurementRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\HeatingIntervals;
use App\Service\RoomAnalysis;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\RoomMetrics;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Kennzahlen je Raum über einen Zeitraum.
 *
 * Geprüft wird gegen eine von Hand nachgerechnete Reihe — und zwar auf beiden Wegen: über
 * die verdichteten Tageskennzahlen und über die Rohdaten. Beide müssen dasselbe
 * ergeben, sonst zeigten zwei Ansichten derselben Anwendung verschiedene Zahlen für
 * denselben Zeitraum.
 */
final class RoomAnalysisTest extends KernelTestCase
{
    use CreatesStructure;

    private const string DAY = '2026-03-10';

    /**
     * Fünf Werte im Stundentakt. Von Hand gerechnet: Mittel 20,0 · Minimum 18,0 ·
     * Maximum 22,0 · Median 20,0 · Soll 21,0 · Abweichung −1,0.
     *
     * Die Zeit unter Soll misst die Abstände zwischen den Punkten: drei Spannen von je
     * einer Stunde liegen unter dem Sollwert, die vierte genau darauf, der letzte Punkt
     * hat keinen Nachfolger.
     *
     * @var list<float>
     */
    private const array TEMPERATURES = [18.0, 19.0, 20.0, 21.0, 22.0];

    public function testTheNumbersMatchTheHandCalculatedSeries(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $this->writeDay($device);

        $metrics = $this->fromRawData($device->getConnection()->getProperty())[0];

        self::assertSame(MetricSource::Raw, $metrics->source);
        self::assertEqualsWithDelta(20.0, $metrics->temperatureAverage, 0.001);
        self::assertEqualsWithDelta(18.0, $metrics->temperatureMinimum, 0.001);
        self::assertEqualsWithDelta(22.0, $metrics->temperatureMaximum, 0.001);
        self::assertEqualsWithDelta(20.0, $metrics->temperatureMedian, 0.001);
        self::assertEqualsWithDelta(21.0, $metrics->targetAverage, 0.001);
        self::assertEqualsWithDelta(-1.0, $metrics->deviation(), 0.001);
        self::assertSame(180, $metrics->minutesBelowTarget);
        self::assertSame(0, $metrics->minutesAboveTarget);
        self::assertSame(10, $metrics->samples);
    }

    public function testBothWaysYieldTheSameNumbers(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $property = $device->getConnection()->getProperty();
        $this->writeDay($device);
        $this->service(Aggregation::class)->daily($property, new \DateTimeImmutable(self::DAY));

        $raw = $this->fromRawData($property)[0];
        $aggregate = $this->analysis()->of($property, $this->wholeDay())[0];

        self::assertSame(MetricSource::Aggregate, $aggregate->source);
        self::assertEqualsWithDelta($raw->temperatureAverage, $aggregate->temperatureAverage, 0.001);
        self::assertEqualsWithDelta($raw->temperatureMinimum, $aggregate->temperatureMinimum, 0.001);
        self::assertEqualsWithDelta($raw->temperatureMaximum, $aggregate->temperatureMaximum, 0.001);
        self::assertEqualsWithDelta($raw->temperatureMedian, $aggregate->temperatureMedian, 0.001);
        self::assertEqualsWithDelta($raw->targetAverage, $aggregate->targetAverage, 0.001);
        self::assertSame($raw->minutesBelowTarget, $aggregate->minutesBelowTarget);
        self::assertSame($raw->samples, $aggregate->samples);
    }

    public function testAFullyCoveredDayIsWellCovered(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $property = $device->getConnection()->getProperty();
        $this->writeDay($device);
        $this->service(Aggregation::class)->daily($property, new \DateTimeImmutable(self::DAY));

        $metrics = $this->analysis()->of($property, $this->wholeDay())[0];

        self::assertSame(1, $metrics->days);
        self::assertEqualsWithDelta(1.0, $metrics->coverage(), 0.001);
        self::assertTrue($metrics->isWellCovered());
    }

    public function testAMonthFromOneDayIsReportedAsThinlyCovered(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $property = $device->getConnection()->getProperty();
        $this->writeDay($device);
        $this->service(Aggregation::class)->daily($property, new \DateTimeImmutable(self::DAY));

        $month = new AnalysisPeriod(
            PeriodPreset::LastMonth,
            $this->moment('2026-03-01', '00:00'),
            $this->moment('2026-04-01', '00:00'),
        );

        $metrics = $this->analysis()->of($property, $month)[0];

        // Ein Monatsmittel aus einem Tag ist kein Monatsmittel.
        self::assertSame(1, $metrics->days);
        self::assertSame(31, $month->days());
        self::assertFalse($metrics->isWellCovered());
    }

    public function testARoomWithoutValuesIsEmptyAndNotZero(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();

        $metrics = $this->analysis()->of($device->getConnection()->getProperty(), $this->wholeDay())[0];

        self::assertTrue($metrics->isEmpty());
        self::assertNull($metrics->temperatureAverage);
        self::assertNull($metrics->deviation());
        self::assertSame(0.0, $metrics->coverage());
    }

    public function testTheHeatingDurationComesFromTheIntervals(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $property = $device->getConnection()->getProperty();
        $this->writeValves($device);
        $this->service(HeatingIntervals::class)->rebuild($device, $this->moment(self::DAY, '00:00'), $this->moment('2026-03-11', '00:00'));

        $metrics = $this->analysis()->of($property, $this->wholeDay())[0];

        // Drei offene Ventilwerte im Fünf-Minuten-Takt: 15 Minuten.
        self::assertSame(900, $metrics->heatingSeconds);
    }

    public function testAComparisonWithoutAPreviousPeriodSaysSo(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $property = $device->getConnection()->getProperty();
        $this->writeDay($device);
        $this->service(Aggregation::class)->daily($property, new \DateTimeImmutable(self::DAY));

        $comparison = $this->analysis()->compare($property, $this->wholeDayWithPrevious())[0];

        // Für den Vortag liegt nichts vor: Dann gibt es keine Veränderung — und keine Null,
        // die eine behauptete.
        self::assertFalse($comparison->temperature()->isKnown());
        self::assertNull($comparison->temperature()->absolute());
        self::assertTrue($comparison->coverageDiffers());
    }

    public function testAComparisonWithBothPeriodsCoveredNamesTheChange(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $property = $device->getConnection()->getProperty();
        $this->writeDay($device);
        $this->writeDayAt($device, '2026-03-09', [19.0, 19.0, 19.0, 19.0, 19.0]);
        $this->service(Aggregation::class)->daily($property, new \DateTimeImmutable(self::DAY));
        $this->service(Aggregation::class)->daily($property, new \DateTimeImmutable('2026-03-09'));

        $comparison = $this->analysis()->compare($property, $this->wholeDayWithPrevious())[0];

        self::assertTrue($comparison->temperature()->isKnown());
        self::assertEqualsWithDelta(1.0, $comparison->temperature()->absolute(), 0.001);
        self::assertFalse($comparison->coverageDiffers());
    }

    public function testTwoWholeYearsAnswerQuickly(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $property = $device->getConnection()->getProperty();
        $room = (int) $this->service(RoomRepository::class)->findActiveFor($property)[0]->getId();
        $this->fillYears($room, '2025-01-01', 730);

        $period = new AnalysisPeriod(
            PeriodPreset::CurrentYear,
            $this->moment('2026-01-01', '00:00'),
            $this->moment('2027-01-01', '00:00'),
            new AnalysisPeriod(PeriodPreset::CurrentYear, $this->moment('2025-01-01', '00:00'), $this->moment('2026-01-01', '00:00')),
        );

        $started = microtime(true);
        $comparison = $this->analysis()->compare($property, $period)[0];
        $seconds = microtime(true) - $started;

        // Der Grund für den Weg über die Tageskennzahlen: Zwei Jahre sind 730 Zeilen,
        // nicht Millionen.
        self::assertSame(365, $comparison->current->days);
        self::assertTrue($comparison->temperature()->isKnown());
        self::assertLessThan(0.5, $seconds, \sprintf('Der Jahresvergleich brauchte %.3f Sekunden.', $seconds));
    }

    /**
     * Zwei Jahre Tageskennzahlen, unmittelbar geschrieben, ohne den Umweg über Rohdaten und
     * Verdichtung.
     */
    private function fillYears(int $room, string $start, int $days): void
    {
        $connection = $this->service(Connection::class);
        $day = new \DateTimeImmutable($start, new \DateTimeZone('Europe/Berlin'));

        for ($index = 0; $index < $days; ++$index) {
            $connection->insert('app_daily_statistic', [
                'day' => $day->modify(\sprintf('+%d days', $index))->format('Y-m-d'),
                'room_id' => $room,
                'samples' => 288,
                'algorithm' => Aggregation::VERSION,
                'computed_at' => $day->format('Y-m-d H:i:sP'),
                'temperature_average' => 20.0 + ($index % 5) / 10,
                'temperature_minimum' => 18.0,
                'temperature_maximum' => 22.0,
                'temperature_median' => 20.0,
                'target_average' => 21.0,
                'valve_average' => 30.0,
                'minutes_above_target' => 100,
                'minutes_below_target' => 200,
            ]);
        }
    }

    /**
     * @return list<RoomMetrics>
     */
    private function fromRawData(Property $property): array
    {
        // Ein angebrochener Tag zwingt auf die Rohdaten — genau das soll geprüft werden.
        $period = new AnalysisPeriod(
            PeriodPreset::Custom,
            $this->moment(self::DAY, '00:00'),
            $this->moment(self::DAY, '23:30'),
        );

        return $this->analysis()->of($property, $period);
    }

    private function wholeDay(): AnalysisPeriod
    {
        return new AnalysisPeriod(PeriodPreset::Yesterday, $this->moment(self::DAY, '00:00'), $this->moment('2026-03-11', '00:00'));
    }

    private function wholeDayWithPrevious(): AnalysisPeriod
    {
        return new AnalysisPeriod(
            PeriodPreset::Yesterday,
            $this->moment(self::DAY, '00:00'),
            $this->moment('2026-03-11', '00:00'),
            new AnalysisPeriod(PeriodPreset::Yesterday, $this->moment('2026-03-09', '00:00'), $this->moment(self::DAY, '00:00')),
        );
    }

    private function writeDay(SmartHomeDevice $device): void
    {
        $this->writeDayAt($device, self::DAY, self::TEMPERATURES);
    }

    /**
     * @param list<float> $temperatures
     */
    private function writeDayAt(SmartHomeDevice $device, string $day, array $temperatures): void
    {
        $measurements = [];

        foreach ($temperatures as $index => $temperature) {
            $moment = $this->moment($day, \sprintf('%02d:00', 8 + $index));

            $measurements[] = new Measurement($device, $moment, MeasurementMetric::Temperature, $temperature);
            $measurements[] = new Measurement($device, $moment, MeasurementMetric::Target, 21.0);
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function writeValves(SmartHomeDevice $device): void
    {
        $measurements = [];

        foreach ([0.0, 60.0, 60.0, 60.0, 0.0] as $index => $valve) {
            $measurements[] = new Measurement(
                $device,
                $this->moment(self::DAY, '08:00')->modify(\sprintf('+%d minutes', $index * 5)),
                MeasurementMetric::Valve,
                $valve,
            );
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function moment(string $day, string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' '.$time.':00', new \DateTimeZone('Europe/Berlin'));
    }

    private function analysis(): RoomAnalysis
    {
        return $this->service(RoomAnalysis::class);
    }

    private function deviceInRoom(): SmartHomeDevice
    {
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');

        $connection = new SmartHomeConnection(
            $property,
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $room, $this->moment('2026-03-01', '00:00'));

        return $device;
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
