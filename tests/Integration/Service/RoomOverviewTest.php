<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\MeasurementRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Service\RoomOverview;
use App\Service\SettingService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use App\ValueObject\RoomTile;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Die Kacheln der Startseite.
 *
 * Drei Zusagen tragen: Ein zu alter Wert wird nicht gezeigt, über Sollwerte wird nicht
 * gemittelt, und die Zahl der Datenbankabfragen wächst nicht mit der Zahl der Räume.
 */
final class RoomOverviewTest extends KernelTestCase
{
    use CreatesStructure;

    public function testItShowsTheMeasuredTemperatureAndTheTargetOfEachDevice(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.5, MeasurementMetric::Target->value => 22.0]);

        $tile = $this->tiles($this->propertyOf($device))[0];

        self::assertTrue($tile->isCurrent());
        self::assertEqualsWithDelta(21.5, $tile->temperature, 0.001);
        self::assertCount(1, $tile->targets);
        self::assertEqualsWithDelta(22.0, $tile->targets[0]->value, 0.001);
        self::assertSame(1, $tile->devices);
    }

    public function testOnlyTheNewestValuePerMetricCounts(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 18.0], '-30 minutes');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.0]);

        self::assertEqualsWithDelta(21.0, $this->tiles($this->propertyOf($device))[0]->temperature, 0.001);
    }

    public function testTwoThermostatsShowBothTargetsAndAveragedTemperatures(): void
    {
        self::bootKernel();
        $first = $this->deviceInRoom('Wohnzimmer');
        $second = $this->addDevice($first, 'fake-2');
        $this->write($first, [MeasurementMetric::Temperature->value => 20.0, MeasurementMetric::Target->value => 18.0]);
        $this->write($second, [MeasurementMetric::Temperature->value => 22.0, MeasurementMetric::Target->value => 22.0]);

        $tile = $this->tiles($this->propertyOf($first))[0];

        // Über gemessene Temperaturen darf gemittelt werden — sie beschreiben denselben
        // Raum. Über Sollwerte nicht: Sie beschreiben zwei Entscheidungen.
        self::assertEqualsWithDelta(21.0, $tile->temperature, 0.001);
        self::assertCount(2, $tile->targets);
        self::assertTrue($tile->targetsDisagree());
        self::assertSame(2, $tile->devices);
    }

    public function testAValueOlderThanTwoIntervalsIsMarkedAsStale(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.0]);

        // Der Takt steht auf fünf Minuten; eine Stunde später ist der Wert nichts mehr wert.
        $tile = $this->tiles($this->propertyOf($device), new MockClock(new \DateTimeImmutable('+1 hour')))[0];

        self::assertTrue($tile->hasReading());
        self::assertTrue($tile->stale);
        self::assertFalse($tile->isCurrent());
    }

    public function testAValueWithinTheIntervalIsCurrent(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.0]);

        self::assertFalse($this->tiles($this->propertyOf($device))[0]->stale);
    }

    public function testTheIntervalOfTheConnectionDecidesWhatIsTooOld(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $connection = $device->getConnection();
        $connection->setPollInterval('PT1H');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);
        $this->write($device, [MeasurementMetric::Temperature->value => 21.0]);

        // Wer stündlich misst, hat nach einer Stunde noch kein Problem.
        $tile = $this->tiles($this->propertyOf($device), new MockClock(new \DateTimeImmutable('+1 hour')))[0];

        self::assertFalse($tile->stale);
    }

    public function testTheHeatingStateComesFromTheValveAndNotFromTheTarget(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [
            MeasurementMetric::Temperature->value => 18.0,
            MeasurementMetric::Target->value => 22.0,
            MeasurementMetric::Valve->value => 0.0,
        ]);

        // Soll über Ist, Ventil zu: Es wird nicht geheizt, auch wenn es danach aussieht.
        self::assertFalse($this->tiles($this->propertyOf($device))[0]->isHeating());
    }

    public function testWithoutAValveNothingIsClaimedAboutHeating(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.0]);

        self::assertNull($this->tiles($this->propertyOf($device))[0]->isHeating());
    }

    public function testARoomWithADeviceButWithoutValuesIsDistinguishedFromOneWithout(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $property = $this->propertyOf($device);
        $this->createRoom($this->service(RoomRepository::class)->findActiveFor($property)[0]->getUnit(), 'Abstellkammer');

        $tiles = $this->byName($this->tiles($property));

        self::assertSame(1, $tiles['Wohnzimmer']->devices);
        self::assertFalse($tiles['Wohnzimmer']->hasReading());
        self::assertSame(0, $tiles['Abstellkammer']->devices);
    }

    public function testADeactivatedRoomIsNotShown(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $property = $this->propertyOf($device);
        $room = $device->getRoom();
        self::assertInstanceOf(Room::class, $room);
        $room->setActive(false);
        $this->service(RoomRepository::class)->save($room);

        self::assertSame([], $this->tiles($property));
    }

    public function testADeactivatedDeviceContributesNoValue(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.0]);
        $device->setActive(false);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        $tile = $this->tiles($this->propertyOf($device))[0];

        self::assertFalse($tile->hasReading());
        self::assertSame(0, $tile->devices);
    }

    public function testTheTilesOfThirtyRoomsCostOneQuery(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $property = $this->propertyOf($device);
        $unit = $this->service(RoomRepository::class)->findActiveFor($property)[0]->getUnit();

        for ($number = 2; $number <= 30; ++$number) {
            $this->createRoom($unit, 'Raum '.$number);
        }

        $logger = new RecordingLogger();
        $tiles = $this->overview($this->countingConnection($logger))->tilesFor($property);

        // Die Zahl der Abfragen hängt nicht an der Zahl der Räume — sonst wären dreißig
        // Räume dreißig Runden zur Datenbank, jedes Mal, wenn jemand die Seite öffnet.
        self::assertCount(30, $tiles);
        self::assertCount(1, $this->statementsIn($logger));
    }

    /**
     * Nur die Anweisungen, nicht der Verbindungsaufbau und die Vorbereitung.
     *
     * @return list<array{level: string, message: string, context: array<string, mixed>}>
     */
    private function statementsIn(RecordingLogger $logger): array
    {
        return array_values(array_filter(
            $logger->entries(),
            static fn (array $entry): bool => str_starts_with($entry['message'], 'Executing'),
        ));
    }

    /**
     * @param list<RoomTile> $tiles
     *
     * @return array<string, RoomTile>
     */
    private function byName(array $tiles): array
    {
        $byName = [];

        foreach ($tiles as $tile) {
            $byName[$tile->room->getName()] = $tile;
        }

        return $byName;
    }

    /**
     * @return list<RoomTile>
     */
    private function tiles(Property $property, ?ClockInterface $clock = null): array
    {
        return $this->overview(null, $clock)->tilesFor($property);
    }

    private function overview(?Connection $database = null, ?ClockInterface $clock = null): RoomOverview
    {
        return new RoomOverview(
            $database ?? $this->service(Connection::class),
            $this->service(RoomRepository::class),
            $this->service(SettingService::class),
            $clock ?? $this->service(ClockInterface::class),
        );
    }

    /**
     * Eine eigene Verbindung, die jede Anweisung protokolliert.
     *
     * Nur so lässt sich zählen, was die Kacheln kosten: Über die geteilte Verbindung liefen
     * auch die Abfragen der Testvorbereitung mit.
     */
    private function countingConnection(RecordingLogger $logger): Connection
    {
        $configuration = new Configuration();
        $configuration->setMiddlewares([new Middleware($logger)]);

        return DriverManager::getConnection($this->service(Connection::class)->getParams(), $configuration);
    }

    /**
     * @param array<string, float> $values
     */
    private function write(SmartHomeDevice $device, array $values, string $moment = '-1 minute'): void
    {
        $measuredAt = new \DateTimeImmutable($moment);
        $measurements = [];

        foreach ($values as $metric => $value) {
            $measurements[] = new Measurement($device, $measuredAt, MeasurementMetric::from($metric), $value);
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function propertyOf(SmartHomeDevice $device): Property
    {
        return $device->getConnection()->getProperty();
    }

    private function addDevice(SmartHomeDevice $first, string $externalId): SmartHomeDevice
    {
        $device = $this->service(DeviceDiscovery::class)->adopt($first->getConnection(), [$externalId => null])[0];
        $device->setRoom($first->getRoom());
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        return $device;
    }

    private function deviceInRoom(string $name): SmartHomeDevice
    {
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), $name);

        $connection = new SmartHomeConnection(
            $property,
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => $room])[0];
        $device->setRoom($room);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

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
