<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Port\Exception\NotReachableException;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Service\LiveReadings;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\LiveReading;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Momentaufnahme.
 *
 * Die wichtigste Zusage steht im zweiten Test: Angezeigt wird nur, was das Gerät
 * tatsächlich liefert. Kein Platzhalter, keine Null, kein Strich.
 */
final class LiveReadingsTest extends KernelTestCase
{
    use CreatesStructure;

    public function testItReportsWhatTheDeviceSends(): void
    {
        self::bootKernel();
        $device = $this->adopt()[0];

        $reading = $this->live()->forDevice($device);

        self::assertTrue($reading->isReachable());
        self::assertTrue($reading->has(Capability::TemperatureRead));
        self::assertNotNull($reading->number(Capability::TemperatureRead));
    }

    public function testWhatADeviceDoesNotReportIsAbsentAndNotZero(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->provider()->useLandscape([[
            'id' => 'ohne-ventil',
            'name' => 'Fühler',
            'model' => 'Attrappe Sensor',
            'base' => 20.0,
            'capabilities' => [Capability::TemperatureRead],
            'unknown' => [],
        ]]);
        $device = $this->adoptAll($connection)[0];

        $reading = $this->live()->forDevice($device);

        // Eine Null wäre die Aussage „Ventil zu". Die hat niemand gemacht.
        self::assertFalse($reading->has(Capability::ValveRead));
        self::assertNull($reading->number(Capability::ValveRead));
        self::assertArrayNotHasKey(Capability::ValveRead->value, $reading->values);
    }

    public function testAnUnreachableSystemShowsNoOldValue(): void
    {
        self::bootKernel();
        $device = $this->adopt()[0];
        $this->provider()->failWith(new NotReachableException('Kein Weg dorthin.'));

        $reading = $this->live()->forDevice($device);

        self::assertFalse($reading->isReachable());
        self::assertSame('live.unreachable', $reading->problem);
        self::assertSame([], $reading->values);
    }

    public function testADeactivatedDeviceIsNotQueried(): void
    {
        self::bootKernel();
        $device = $this->adopt()[0];
        $device->setActive(false);
        $this->devices()->save($device);

        $reading = $this->live()->forDevice($device);

        self::assertFalse($reading->isReachable());
        self::assertSame('live.inactive', $reading->problem);
    }

    public function testADeviceTheSystemNoLongerKnowsIsSaidToBeSilent(): void
    {
        self::bootKernel();
        $device = $this->adopt()[0];
        $this->provider()->useLandscape([]);

        $reading = $this->live()->forDevice($device);

        self::assertSame('live.silent', $reading->problem);
    }

    public function testEveryReadingCarriesTheMomentItWasTaken(): void
    {
        self::bootKernel();
        $device = $this->adopt()[0];

        // Ein Wert ohne Zeitangabe ist wertlos — niemand weiß, ob er von jetzt ist oder
        // von gestern.
        $before = new \DateTimeImmutable('-1 minute');

        self::assertGreaterThan($before, $this->live()->forDevice($device)->checkedAt);
    }

    public function testARoomShowsEveryDeviceOfIt(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $room = $this->room($connection);
        $devices = $this->adoptAll($connection);
        $this->putInRoom([$devices[0], $devices[1]], $room);

        $live = $this->live()->forRoom($room);

        self::assertCount(2, $live->readings);
    }

    public function testTwoThermostatsInOneRoomKeepTheirOwnTargets(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $room = $this->room($connection);
        $devices = $this->adoptAll($connection);
        $this->putInRoom([$devices[0], $devices[1]], $room);

        $provider = $this->provider();
        $provider->execute($this->action($devices[0], 18.0));
        $provider->execute($this->action($devices[1], 22.0));

        $live = $this->live()->forRoom($room);
        $targets = array_map(static fn (array $target): float => $target['value'], $live->targets());
        sort($targets);

        // Zwei Sollwerte ergeben keinen dritten. Der Widerspruch bleibt stehen.
        self::assertSame([18.0, 22.0], $targets);
        self::assertTrue($live->targetsDisagree());
    }

    public function testTheRoomAveragesOnlyTheMeasuredTemperatures(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $room = $this->room($connection);
        $devices = $this->adoptAll($connection);
        $this->putInRoom([$devices[0], $devices[1]], $room);

        $live = $this->live()->forRoom($room);

        $measured = array_map(
            static fn (LiveReading $reading): float => $reading->number(Capability::TemperatureRead) ?? 0.0,
            $live->readings,
        );

        self::assertEqualsWithDelta(array_sum($measured) / 2, $live->averageTemperature(), 0.0001);
    }

    public function testARoomWithoutDevicesHasNoTemperature(): void
    {
        self::bootKernel();
        $connection = $this->connection();

        $live = $this->live()->forRoom($this->room($connection));

        self::assertSame([], $live->readings);
        self::assertNull($live->averageTemperature());
    }

    public function testThirtyDevicesAreReadInOneGo(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->provider()->useLandscape($this->manyDevices(30));

        $devices = $this->adoptAll($connection);
        $readings = $this->live()->read($devices);

        self::assertCount(30, $readings);
        self::assertTrue($readings[0]->isReachable());
    }

    /**
     * @return list<array{id: string, name: string, model: string, base: float, capabilities: list<Capability>, unknown: list<string>}>
     */
    private function manyDevices(int $count): array
    {
        $devices = [];

        for ($number = 1; $number <= $count; ++$number) {
            $devices[] = [
                'id' => \sprintf('viele-%02d', $number),
                'name' => \sprintf('Gerät %02d', $number),
                'model' => 'Attrappe Thermostat',
                'base' => 20.0,
                'capabilities' => [Capability::TemperatureRead, Capability::TemperatureTarget, Capability::TemperatureWrite],
                'unknown' => [],
            ];
        }

        return $devices;
    }

    private function action(SmartHomeDevice $device, float $target): ControlAction
    {
        return new ControlAction($device->getExternalId(), Capability::TemperatureWrite, $target, 'Prüfung');
    }

    /**
     * @param list<SmartHomeDevice> $devices
     */
    private function putInRoom(array $devices, Room $room): void
    {
        array_walk($devices, static function (SmartHomeDevice $device) use ($room): void {
            $device->setRoom($room);
        });

        $this->devices()->saveAll($devices);
    }

    /**
     * @return list<SmartHomeDevice>
     */
    private function adopt(): array
    {
        return $this->adoptAll($this->connection());
    }

    /**
     * @return list<SmartHomeDevice>
     */
    private function adoptAll(SmartHomeConnection $connection): array
    {
        $discovery = $this->service(DeviceDiscovery::class);
        $selection = [];

        foreach ($discovery->offers($connection) as $offer) {
            $selection[$offer->candidate->externalId] = null;
        }

        return $discovery->adopt($connection, $selection);
    }

    private function connection(): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function room(SmartHomeConnection $connection): Room
    {
        return $this->createRoom($this->createUnit($connection->getProperty(), 'Wohnung'), 'Wohnzimmer');
    }

    private function live(): LiveReadings
    {
        return $this->service(LiveReadings::class);
    }

    private function devices(): SmartHomeDeviceRepository
    {
        return $this->service(SmartHomeDeviceRepository::class);
    }

    private function provider(): FakeSmartHomeProvider
    {
        return $this->service(FakeSmartHomeProvider::class);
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
