<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\ConnectionState;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Service\SettingService;
use App\Service\SystemHealth;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Der Zustand der Anlage.
 *
 * Der wichtigste Fall ist der stille: Steht die Abfrage, sehen die Kacheln weiter
 * plausibel aus. Nur diese Auskunft verrät es.
 */
final class SystemHealthTest extends KernelTestCase
{
    use CreatesStructure;

    public function testAFreshInstallationIsNotTroubledButAlsoNotSetUp(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');

        $state = $this->health()->of($property);

        // Ohne Verbindung ist nichts gestört — es ist nur noch nichts angeschlossen.
        self::assertFalse($state->isTroubled());
        self::assertFalse($state->isSetUp());
        self::assertSame(0, $state->devices);
        self::assertNull($state->lastSuccess);
    }

    public function testItCountsActiveRoomsAndDevices(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $property = $connection->getProperty();
        $this->createRoom($this->createUnit($property, 'Wohnung'), 'Bad');
        $this->adopt($connection, 'fake-1');

        $state = $this->health()->of($property);

        self::assertSame(1, $state->rooms);
        self::assertSame(1, $state->devices);
        self::assertTrue($state->isSetUp());
    }

    public function testADeactivatedDeviceIsNotCounted(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $device = $this->adopt($connection, 'fake-1');
        $device->setActive(false);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        self::assertSame(0, $this->health()->of($connection->getProperty())->devices);
    }

    public function testAConnectionThatWasNeverPolledIsReported(): void
    {
        self::bootKernel();
        $connection = $this->connection();

        // Eingerichtet, aber noch nie erfolgreich: Sonst wartet jemand auf Werte, die nie
        // kommen.
        self::assertTrue($this->health()->of($connection->getProperty())->overdue);
    }

    public function testARecentPollIsNotOverdue(): void
    {
        self::bootKernel();
        $connection = $this->succeededAt(new \DateTimeImmutable('-1 minute'));

        $state = $this->health()->of($connection->getProperty());

        self::assertFalse($state->overdue);
        self::assertNotNull($state->lastSuccess);
    }

    public function testAPollOlderThanTwoIntervalsIsOverdue(): void
    {
        self::bootKernel();
        $connection = $this->succeededAt(new \DateTimeImmutable('-1 hour'));

        // Der Takt steht auf fünf Minuten. Nach einer Stunde ist das kein Aussetzer mehr.
        self::assertTrue($this->health()->of($connection->getProperty())->overdue);
    }

    public function testABrokenConnectionIsNamed(): void
    {
        self::bootKernel();
        $connection = $this->succeededAt(new \DateTimeImmutable('-1 minute'));
        // Ein einziger Fehlschlag mit Grenze eins genügt, um sie zu bremsen.
        $connection->failed('Kein Weg dorthin.', 1);
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        self::assertSame(ConnectionState::Error, $connection->getState());

        $state = $this->health()->of($connection->getProperty());

        self::assertTrue($state->isTroubled());
        self::assertCount(1, $state->broken);
        self::assertSame('Anlage', $state->broken[0]->getName());
    }

    public function testABatteryBelowTheThresholdIsWarnedAbout(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $device = $this->adopt($connection, 'fake-1');
        $device->setBattery(9);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        $warnings = $this->health()->of($connection->getProperty())->batteries;

        self::assertCount(1, $warnings);
        self::assertSame(9, $warnings[0]->percent);
    }

    public function testABatteryAboveTheThresholdIsQuiet(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $device = $this->adopt($connection, 'fake-1');
        $device->setBattery(80);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        self::assertSame([], $this->health()->of($connection->getProperty())->batteries);
    }

    public function testADeviceWithoutABatteryReportIsNoWarning(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $device = $this->adopt($connection, 'fake-1');
        $device->setBattery(null);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        // Ein Gerät ohne Batterieauskunft hat keine leere Batterie — es hat keine Auskunft.
        self::assertSame([], $this->health()->of($connection->getProperty())->batteries);
    }

    public function testTheThresholdComesFromTheSettings(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $device = $this->adopt($connection, 'fake-1');
        $device->setBattery(30);
        $this->service(SmartHomeDeviceRepository::class)->save($device);
        $this->service(SettingService::class)->set('device.battery_warning', '50', null);

        self::assertCount(1, $this->health()->of($connection->getProperty())->batteries);
    }

    private function succeededAt(\DateTimeImmutable $moment): SmartHomeConnection
    {
        $connection = $this->connection();
        $connection->succeeded($moment);
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function adopt(SmartHomeConnection $connection, string $externalId): SmartHomeDevice
    {
        return $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
    }

    private function connection(?Property $property = null): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $property ?? $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function health(): SystemHealth
    {
        return $this->service(SystemHealth::class);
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
