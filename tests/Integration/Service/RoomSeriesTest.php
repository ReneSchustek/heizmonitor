<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\Measurement;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\ChartResolution;
use App\Enum\ControlOperation;
use App\Enum\MeasurementMetric;
use App\Enum\PeriodPreset;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\RoomSeries;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\ChartSeries;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Der Verlauf eines Raums.
 *
 * Der wichtigste Test ist der über die Lücke. Eine durchgezogene Linie über acht
 * fehlende Stunden behauptet Messwerte, die es nicht gibt — und sieht dabei aus wie eine
 * lückenlose Messung.
 */
final class RoomSeriesTest extends KernelTestCase
{
    use CreatesStructure;

    private const string DAY = '2026-03-10';

    public function testItDrawsOneLinePerDeviceAndMetric(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();
        $this->write($room, 'fake-1', '08:00', [20.0, 20.5, 21.0]);

        $chart = $this->series()->of($room, $this->day());

        self::assertSame(ChartResolution::Raw, $chart->resolution);
        // Eine Linie für die gemessene Temperatur, eine für den Sollwert.
        self::assertCount(2, $chart->series);
        self::assertFalse($chart->isEmpty());
    }

    public function testAGapBreaksTheLineInsteadOfBridgingIt(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();
        $this->write($room, 'fake-1', '08:00', [20.0, 20.5]);
        $this->write($room, 'fake-1', '16:00', [21.0, 21.5]);

        $chart = $this->series()->of($room, $this->day());
        $temperature = $this->seriesOf($chart->series, MeasurementMetric::Temperature->value);

        // Acht Stunden ohne Werte: zwei Abschnitte, nicht eine durchgezogene Linie.
        self::assertCount(2, $temperature->segments);
        self::assertCount(2, $temperature->segments[0]);
        self::assertCount(2, $temperature->segments[1]);
        self::assertCount(4, $temperature->points());
    }

    public function testOnlyActionsOnDevicesOfTheRoomAreListed(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();
        $other = $this->createRoom($room->getUnit(), 'Küche');
        $device = $this->service(SmartHomeDeviceRepository::class)->findForRoom($room)[0];
        $group = new ControlCommandGroup($room->getProperty(), ControlOperation::SetTarget, 'Test', $this->moment(self::DAY, '09:00'));
        $command = new ControlCommand($group, $device, ControlOperation::SetTarget, ['celsius' => 20.0], $this->moment(self::DAY, '09:00'));
        $group->addCommand($command);
        $this->service(EntityManagerInterface::class)->persist($command);
        $this->service(ControlCommandGroupRepository::class)->save($group);

        self::assertCount(1, $this->series()->of($room, $this->day())->actions);
        self::assertCount(0, $this->series()->of($other, $this->day())->actions);
    }

    public function testTwoDevicesGiveTwoDistinguishableLines(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();
        $this->addDevice($room, 'fake-2');
        $this->write($room, 'fake-1', '08:00', [20.0, 20.5]);
        $this->write($room, 'fake-2', '08:00', [22.0, 22.5]);

        $chart = $this->series()->of($room, $this->day());
        $numbers = array_map(static fn (ChartSeries $series): int => $series->number, $chart->series);

        // Vier Linien, vier Nummern: Die Gestaltung macht daraus vier Strichmuster.
        self::assertCount(4, $chart->series);
        self::assertSame($numbers, array_unique($numbers));
    }

    public function testDevicesWithTheSameNameAreNotAveraged(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();
        $this->addDevice($room, 'fake-2');

        foreach ($this->service(SmartHomeDeviceRepository::class)->findForRoom($room) as $device) {
            $device->rename('Thermostat');
        }

        $this->service(EntityManagerInterface::class)->flush();
        $this->write($room, 'fake-1', '08:00', [20.0, 20.5]);
        $this->write($room, 'fake-2', '08:00', [22.0, 22.5]);

        self::assertCount(4, $this->series()->of($room, $this->day())->series);
    }

    public function testTheDrawingKeepsTheOrderOfTheValues(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();
        $this->write($room, 'fake-1', '08:00', [18.0, 22.0]);

        $chart = $this->series()->of($room, $this->day());
        $points = $this->seriesOf($chart->series, MeasurementMetric::Temperature->value)->points();

        // Oben ist warm: Der wärmere Wert hat den kleineren y-Wert.
        self::assertLessThan($points[0]->y, $points[1]->y);
        // Später ist weiter rechts.
        self::assertGreaterThan($points[0]->x, $points[1]->x);
    }

    public function testALongPeriodIsDrawnFromTheDailyValues(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();
        $property = $room->getProperty();
        $this->write($room, 'fake-1', '08:00', [20.0, 21.0]);
        $this->service(Aggregation::class)->daily($property, new \DateTimeImmutable(self::DAY));

        $month = new AnalysisPeriod(
            PeriodPreset::LastMonth,
            $this->moment('2026-03-01', '00:00'),
            $this->moment('2026-04-01', '00:00'),
        );

        $chart = $this->series()->of($room, $month);

        // Ein Monat in Fünf-Minuten-Schritten wären zehntausend Punkte in einer Zeichnung,
        // die tausend Bildpunkte breit ist.
        self::assertSame(ChartResolution::Daily, $chart->resolution);
        self::assertCount(2, $chart->series);
        self::assertSame($room->getName(), $chart->series[0]->name);
    }

    public function testAWeekIsDrawnFromHourlyMeans(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();
        $this->write($room, 'fake-1', '08:00', [20.0, 21.0]);

        $week = new AnalysisPeriod(
            PeriodPreset::Last7Days,
            $this->moment(self::DAY, '00:00'),
            $this->moment('2026-03-17', '00:00'),
        );

        $chart = $this->series()->of($room, $week);

        self::assertSame(ChartResolution::Hourly, $chart->resolution);
        // Zwei Messpunkte derselben Stunde ergeben einen Punkt.
        self::assertCount(1, $this->seriesOf($chart->series, MeasurementMetric::Temperature->value)->points());
    }

    public function testARoomWithoutValuesHasAnEmptyChart(): void
    {
        self::bootKernel();
        $room = $this->roomWithDevice();

        $chart = $this->series()->of($room, $this->day());

        self::assertTrue($chart->isEmpty());
        self::assertSame([], $chart->series);
        self::assertNull($chart->lowest);
    }

    /**
     * @param list<ChartSeries> $series
     */
    private function seriesOf(array $series, string $kind): ChartSeries
    {
        foreach ($series as $entry) {
            if ($entry->kind === $kind) {
                return $entry;
            }
        }

        self::fail(\sprintf('Keine Reihe für "%s".', $kind));
    }

    /**
     * @param list<float> $temperatures
     */
    private function write(Room $room, string $externalId, string $start, array $temperatures): void
    {
        $device = $this->deviceOf($room, $externalId);
        $moment = $this->moment(self::DAY, $start);
        $measurements = [];

        foreach ($temperatures as $index => $temperature) {
            $at = $moment->modify(\sprintf('+%d minutes', $index * 5));

            $measurements[] = new Measurement($device, $at, MeasurementMetric::Temperature, $temperature);
            $measurements[] = new Measurement($device, $at, MeasurementMetric::Target, 21.0);
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function deviceOf(Room $room, string $externalId): SmartHomeDevice
    {
        foreach ($this->service(SmartHomeDeviceRepository::class)->findForRoom($room) as $device) {
            if ($device->getExternalId() === $externalId) {
                return $device;
            }
        }

        self::fail(\sprintf('Kein Gerät "%s" im Raum.', $externalId));
    }

    private function day(): AnalysisPeriod
    {
        return new AnalysisPeriod(
            PeriodPreset::Yesterday,
            $this->moment(self::DAY, '00:00'),
            $this->moment('2026-03-11', '00:00'),
        );
    }

    private function moment(string $day, string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' '.$time.':00', new \DateTimeZone('Europe/Berlin'));
    }

    private function series(): RoomSeries
    {
        return $this->service(RoomSeries::class);
    }

    private function addDevice(Room $room, string $externalId): void
    {
        $connection = $this->service(SmartHomeConnectionRepository::class)->findFor($room->getProperty())[0];
        $device = $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
        $this->service(DeviceRooms::class)->place($device, $room, $this->moment('2026-03-01', '00:00'));
    }

    private function roomWithDevice(): Room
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

        return $room;
    }
}
