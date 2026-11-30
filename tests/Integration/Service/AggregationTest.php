<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\DailyStatistic;
use App\Entity\Measurement;
use App\Entity\MonthlyStatistic;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Enum\TemperatureSource;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\DailyStatisticRepository;
use App\Repository\MeasurementRepository;
use App\Repository\MonthlyStatisticRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Tests\Support\CreatesStructure;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Verdichtung.
 *
 * Der testpflichtigste Teil der Anwendung. Ein Rechenfehler fällt erst auf, wenn die
 * Rohdaten gelöscht sind — und dann ist er nicht mehr zu beheben. Deshalb wird hier gegen
 * einen Bestand geprüft, dessen Kennzahlen von Hand nachgerechnet sind.
 */
final class AggregationTest extends KernelTestCase
{
    use CreatesStructure;

    /**
     * Ein Tag mit fünf Messpunkten. Von Hand gerechnet:
     * Mittel 20,0 · Minimum 18,0 · Maximum 22,0 · Median 20,0.
     *
     * @var list<float>
     */
    private const array TEMPERATURES = [18.0, 19.0, 20.0, 21.0, 22.0];

    private const string DAY = '2026-03-10';

    public function testItComputesTheNumbersOfADayAsCalculatedByHand(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, self::TEMPERATURES);

        $this->aggregation()->daily($device->getConnection()->getProperty(), $this->day());

        $statistic = $this->dailyFor($device);

        self::assertNotNull($statistic);
        self::assertSame(5, $statistic->getValues()->samples);
        self::assertEqualsWithDelta(20.0, $statistic->getValues()->temperature(), 0.001);
        self::assertEqualsWithDelta(18.0, (float) $statistic->getValues()->temperatureMinimum, 0.001);
        self::assertEqualsWithDelta(22.0, (float) $statistic->getValues()->temperatureMaximum, 0.001);
        self::assertEqualsWithDelta(20.0, $statistic->getValues()->median(), 0.001);
    }

    public function testEverySetCarriesTheVersionOfTheProcedure(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, self::TEMPERATURES);

        $this->aggregation()->daily($device->getConnection()->getProperty(), $this->day());

        self::assertSame(Aggregation::VERSION, $this->dailyFor($device)?->getAlgorithm());
    }

    public function testTheNumberOfSamplesIsPartOfTheResult(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, [20.0, 20.0]);

        $this->aggregation()->daily($device->getConnection()->getProperty(), $this->day());

        // Ein Mittel aus zwei Punkten ist etwas anderes als eines aus 288. Ohne die Zahl
        // sieht man den Unterschied nie.
        self::assertSame(2, $this->dailyFor($device)?->getValues()->samples);
    }

    public function testTheTimeAboveAndBelowTargetIsMeasuredBetweenThePoints(): void
    {
        self::bootKernel();
        $device = $this->device();

        // Drei Punkte im Abstand von zehn Minuten: zwei Spannen. Die erste über Soll, die
        // zweite darunter. Der letzte Punkt hat keinen Nachfolger und zählt nicht mit.
        $this->write($device, '08:00', [MeasurementMetric::Temperature->value => 22.0, MeasurementMetric::Target->value => 21.0]);
        $this->write($device, '08:10', [MeasurementMetric::Temperature->value => 20.0, MeasurementMetric::Target->value => 21.0]);
        $this->write($device, '08:20', [MeasurementMetric::Temperature->value => 21.0, MeasurementMetric::Target->value => 21.0]);

        $this->aggregation()->daily($device->getConnection()->getProperty(), $this->day());

        $values = $this->dailyFor($device)?->getValues();

        self::assertNotNull($values);
        self::assertSame(10, $values->minutesAboveTarget);
        self::assertSame(10, $values->minutesBelowTarget);
    }

    public function testRunningTwiceChangesNothingAndCreatesNoDuplicate(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, self::TEMPERATURES);
        $property = $device->getConnection()->getProperty();

        $this->aggregation()->daily($property, $this->day());
        $first = $this->dailyFor($device)?->getValues()->temperatureAverage;

        $this->service(EntityManagerInterface::class)->clear();
        $this->aggregation()->daily($property, $this->day());

        self::assertCount(1, $this->statistics()->findAll());
        self::assertSame($first, $this->dailyFor($device)?->getValues()->temperatureAverage);
    }

    public function testARoomGetsItsOwnSetFromTheDevicesThatWereInIt(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $room = $this->room($property, 'Wohnzimmer');
        $this->service(DeviceRooms::class)->place($device, $room, new \DateTimeImmutable(self::DAY.' 00:00:00'));

        $this->writeDay($device, self::TEMPERATURES);
        $this->aggregation()->daily($property, $this->day());

        $forRoom = $this->statistics()->findOneBy(['room' => $room, 'day' => $this->day()]);

        self::assertInstanceOf(DailyStatistic::class, $forRoom);
        self::assertEqualsWithDelta(20.0, $forRoom->getValues()->temperature(), 0.001);
    }

    public function testTheRoomTemperatureComesFromTheBestRankThatMeasured(): void
    {
        self::bootKernel();
        $regulator = $this->device();
        $property = $regulator->getConnection()->getProperty();
        $room = $this->room($property, 'Wohnzimmer');
        $sensor = $this->service(DeviceDiscovery::class)->adopt($regulator->getConnection(), ['fake-2' => null])[0];
        $sensor->setChosenTemperatureSource(TemperatureSource::RoomSensor);
        $this->service(SmartHomeDeviceRepository::class)->save($sensor);

        foreach ([$regulator, $sensor] as $device) {
            $this->service(DeviceRooms::class)->place($device, $room, new \DateTimeImmutable(self::DAY.' 00:00:00'));
        }

        // Der Regler misst 20 im Mittel, der Fühler 22. Gemittelt stünden 21 da.
        $this->writeDay($regulator, self::TEMPERATURES);
        $this->writeDay($sensor, [22.0, 22.0, 22.0, 22.0, 22.0]);
        $this->aggregation()->daily($property, $this->day());

        $forRoom = $this->statistics()->findOneBy(['room' => $room, 'day' => $this->day()]);
        $forRegulator = $this->dailyFor($regulator);

        self::assertInstanceOf(DailyStatistic::class, $forRoom);
        self::assertEqualsWithDelta(22.0, $forRoom->getValues()->temperature(), 0.001);
        // Das Gerät selbst behält seine eigenen Werte.
        self::assertNotNull($forRegulator);
        self::assertEqualsWithDelta(20.0, $forRegulator->getValues()->temperature(), 0.001);
    }

    public function testAnUnusedDeviceDoesNotCountForTheRoom(): void
    {
        self::bootKernel();
        $regulator = $this->device();
        $property = $regulator->getConnection()->getProperty();
        $room = $this->room($property, 'Wohnzimmer');
        $socket = $this->service(DeviceDiscovery::class)->adopt($regulator->getConnection(), ['fake-2' => null])[0];
        $socket->setChosenTemperatureSource(TemperatureSource::Unused);
        $this->service(SmartHomeDeviceRepository::class)->save($socket);

        foreach ([$regulator, $socket] as $device) {
            $this->service(DeviceRooms::class)->place($device, $room, new \DateTimeImmutable(self::DAY.' 00:00:00'));
        }

        $this->writeDay($regulator, self::TEMPERATURES);
        $this->writeDay($socket, [10.0, 10.0, 10.0, 10.0, 10.0]);
        $this->aggregation()->daily($property, $this->day());

        $forRoom = $this->statistics()->findOneBy(['room' => $room, 'day' => $this->day()]);

        self::assertInstanceOf(DailyStatistic::class, $forRoom);
        self::assertEqualsWithDelta(20.0, $forRoom->getValues()->temperature(), 0.001);
    }

    public function testADeviceWithoutARoomProducesNoRoomSet(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, self::TEMPERATURES);

        $this->aggregation()->daily($device->getConnection()->getProperty(), $this->day());

        // Kein erfundener Raum: Was keinem zugeordnet war, taucht in keinem Raum auf.
        self::assertSame([], $this->statistics()->findBy(['device' => null]));
    }

    public function testTheDayBoundaryFollowsTheTimezoneOfTheProperty(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();

        // 23:30 Ortszeit gehört zum 10. März. 00:30 Ortszeit des 11. ist in UTC noch der 10.
        // um 23:30 und dürfte trotzdem nicht in diesen Tag fallen.
        $this->writeAt($device, new \DateTimeImmutable('2026-03-10 23:30:00', new \DateTimeZone('Europe/Berlin')), 21.0);
        $this->writeAt($device, new \DateTimeImmutable('2026-03-11 00:30:00', new \DateTimeZone('Europe/Berlin')), 25.0);

        $this->aggregation()->daily($property, $this->day());

        $statistic = $this->dailyFor($device);

        self::assertNotNull($statistic);
        self::assertSame(1, $statistic->getValues()->samples);
        self::assertEqualsWithDelta(21.0, $statistic->getValues()->temperature(), 0.001);
    }

    public function testADayWithATimeChangeKeepsAllItsHours(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $zone = new \DateTimeZone('Europe/Berlin');

        // Der 29. März 2026 ist der Tag der Umstellung: Er hat 23 Stunden. Beide Werte
        // gehören hinein — auch der nach der Umstellung.
        $this->writeAt($device, new \DateTimeImmutable('2026-03-29 01:30:00', $zone), 18.0);
        $this->writeAt($device, new \DateTimeImmutable('2026-03-29 23:30:00', $zone), 22.0);

        $this->aggregation()->daily($property, new \DateTimeImmutable('2026-03-29'));

        $statistic = $this->statistics()->findOneBy(['device' => $device, 'day' => new \DateTimeImmutable('2026-03-29')]);

        self::assertInstanceOf(DailyStatistic::class, $statistic);
        self::assertSame(2, $statistic->getValues()->samples);
    }

    public function testTheMonthIsBuiltFromTheDaysAndWeightedBySamples(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();

        // Ein Tag mit vier Punkten um 20 Grad, ein Tag mit einem Punkt bei 30 Grad.
        // Gewichtet: (4*20 + 1*30) / 5 = 22. Ungewichtet wären es 25, und ein Tag mit einem
        // einzigen Wert zählte so viel wie einer mit vieren.
        $this->writeDayAt($device, '2026-03-10', [20.0, 20.0, 20.0, 20.0]);
        $this->writeDayAt($device, '2026-03-11', [30.0]);

        $this->aggregation()->daily($property, new \DateTimeImmutable('2026-03-10'));
        $this->aggregation()->daily($property, new \DateTimeImmutable('2026-03-11'));
        $this->aggregation()->monthly($property, new \DateTimeImmutable('2026-03-01'));

        $month = $this->months()->findOneBy(['device' => $device]);

        self::assertInstanceOf(MonthlyStatistic::class, $month);
        self::assertSame(2, $month->getDays());
        self::assertSame(5, $month->getValues()->samples);
        self::assertEqualsWithDelta(22.0, $month->getValues()->temperature(), 0.001);
    }

    public function testTheMonthlyRunIsRepeatableAsWell(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $this->writeDay($device, self::TEMPERATURES);

        $this->aggregation()->daily($property, $this->day());
        $this->aggregation()->monthly($property, new \DateTimeImmutable('2026-03-01'));
        $this->aggregation()->monthly($property, new \DateTimeImmutable('2026-03-01'));

        self::assertCount(1, $this->months()->findAll());
    }

    public function testADayWithoutMeasurementsProducesNoSet(): void
    {
        self::bootKernel();
        $device = $this->device();

        $written = $this->aggregation()->daily($device->getConnection()->getProperty(), $this->day());

        // Keine Zeile mit Nullen: Ein Tag ohne Messung hat keine Kennzahlen.
        self::assertSame(0, $written);
        self::assertSame([], $this->statistics()->findAll());
    }

    /**
     * @param list<float> $temperatures
     */
    private function writeDay(SmartHomeDevice $device, array $temperatures): void
    {
        $this->writeDayAt($device, self::DAY, $temperatures);
    }

    /**
     * @param list<float> $temperatures
     */
    private function writeDayAt(SmartHomeDevice $device, string $day, array $temperatures): void
    {
        $zone = new \DateTimeZone('Europe/Berlin');
        $measurements = [];

        foreach ($temperatures as $index => $temperature) {
            $moment = new \DateTimeImmutable(\sprintf('%s %02d:00:00', $day, 8 + $index), $zone);
            $measurements[] = new Measurement($device, $moment, MeasurementMetric::Temperature, $temperature);
        }

        $this->measurements()->saveAll($measurements);
    }

    /**
     * @param array<string, float> $values
     */
    private function write(SmartHomeDevice $device, string $time, array $values): void
    {
        $moment = new \DateTimeImmutable(self::DAY.' '.$time.':00', new \DateTimeZone('Europe/Berlin'));
        $measurements = [];

        foreach ($values as $metric => $value) {
            $measurements[] = new Measurement($device, $moment, MeasurementMetric::from($metric), $value);
        }

        $this->measurements()->saveAll($measurements);
    }

    private function writeAt(SmartHomeDevice $device, \DateTimeImmutable $moment, float $temperature): void
    {
        $this->measurements()->saveAll([
            new Measurement($device, $moment, MeasurementMetric::Temperature, $temperature),
        ]);
    }

    private function dailyFor(SmartHomeDevice $device): ?DailyStatistic
    {
        $statistic = $this->statistics()->findOneBy(['device' => $device, 'day' => $this->day()]);

        return $statistic instanceof DailyStatistic ? $statistic : null;
    }

    private function day(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::DAY);
    }

    private function device(): SmartHomeDevice
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
    }

    private function room(Property $property, string $name): Room
    {
        return $this->createRoom($this->createUnit($property, 'Wohnung'), $name);
    }

    private function aggregation(): Aggregation
    {
        return $this->service(Aggregation::class);
    }

    private function statistics(): DailyStatisticRepository
    {
        return $this->service(DailyStatisticRepository::class);
    }

    private function months(): MonthlyStatisticRepository
    {
        return $this->service(MonthlyStatisticRepository::class);
    }

    private function measurements(): MeasurementRepository
    {
        return $this->service(MeasurementRepository::class);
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
