<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\DeviceRoomAssignmentRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Raumzuordnung über die Zeit.
 *
 * Sie ist die Antwort auf eine Frage, die sonst nicht zu beantworten wäre: In welchem Raum
 * ist ein Messwert vom letzten Winter entstanden, wenn das Gerät seither umgezogen ist?
 */
final class DeviceRoomsTest extends KernelTestCase
{
    use CreatesStructure;

    public function testPlacingADeviceOpensAPeriod(): void
    {
        self::bootKernel();
        $device = $this->device();
        $room = $this->room($device, 'Bad');

        $this->rooms()->place($device, $room, new \DateTimeImmutable('2026-01-01 00:00:00'));

        $open = $this->assignments()->openFor($device);

        self::assertNotNull($open);
        self::assertSame($room, $open->getRoom());
        self::assertSame($room, $device->getRoom());
    }

    public function testPlacingItAgainInTheSameRoomChangesNothing(): void
    {
        self::bootKernel();
        $device = $this->device();
        $room = $this->room($device, 'Bad');

        $this->rooms()->place($device, $room);
        $this->rooms()->place($device, $room);

        self::assertCount(1, $this->assignments()->historyOf($device));
    }

    public function testAMoveClosesTheOldPeriodAndOpensANewOne(): void
    {
        self::bootKernel();
        $device = $this->device();
        $first = $this->room($device, 'Wohnzimmer');
        $second = $this->room($device, 'Bad');

        $this->rooms()->place($device, $first, new \DateTimeImmutable('2026-01-01 00:00:00'));
        $this->rooms()->place($device, $second, new \DateTimeImmutable('2026-06-01 00:00:00'));

        $history = $this->assignments()->historyOf($device);

        self::assertCount(2, $history);
        self::assertFalse($history[0]->isOpen());
        self::assertTrue($history[1]->isOpen());
    }

    public function testTheRoomOfBackThenStaysTheRoomOfBackThen(): void
    {
        self::bootKernel();
        $device = $this->device();
        $first = $this->room($device, 'Wohnzimmer');
        $second = $this->room($device, 'Bad');

        $this->rooms()->place($device, $first, new \DateTimeImmutable('2026-01-01 00:00:00'));
        $this->rooms()->place($device, $second, new \DateTimeImmutable('2026-06-01 00:00:00'));

        // Der Umzug ändert die Vergangenheit nicht: Was im März gemessen wurde, ist im
        // Wohnzimmer gemessen worden.
        self::assertSame($first, $this->rooms()->roomAt($device, new \DateTimeImmutable('2026-03-15 12:00:00')));
        self::assertSame($second, $this->rooms()->roomAt($device, new \DateTimeImmutable('2026-07-15 12:00:00')));
    }

    public function testBeforeTheFirstAssignmentThereIsNoRoom(): void
    {
        self::bootKernel();
        $device = $this->device();

        $this->rooms()->place($device, $this->room($device, 'Bad'), new \DateTimeImmutable('2026-01-01 00:00:00'));

        // Kein erfundener Raum für die Zeit davor: Damals gehörte das Gerät nirgendwohin.
        self::assertNull($this->rooms()->roomAt($device, new \DateTimeImmutable('2025-12-31 23:59:59')));
    }

    public function testTakingADeviceOutOfItsRoomClosesThePeriod(): void
    {
        self::bootKernel();
        $device = $this->device();

        $this->rooms()->place($device, $this->room($device, 'Bad'), new \DateTimeImmutable('2026-01-01 00:00:00'));
        $this->rooms()->place($device, null, new \DateTimeImmutable('2026-02-01 00:00:00'));

        self::assertNull($this->assignments()->openFor($device));
        self::assertNull($device->getRoom());
        self::assertCount(1, $this->assignments()->historyOf($device), 'Der alte Zeitraum bleibt stehen.');
    }

    public function testAdoptingWithARoomAlreadyOpensAPeriod(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $room = $this->createRoom($this->createUnit($connection->getProperty(), 'Wohnung'), 'Bad');

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => $room])[0];

        self::assertNotNull($this->assignments()->openFor($device));
    }

    private function device(): SmartHomeDevice
    {
        return $this->service(DeviceDiscovery::class)->adopt($this->connection(), ['fake-1' => null])[0];
    }

    private function room(SmartHomeDevice $device, string $name): Room
    {
        return $this->createRoom(
            $this->createUnit($device->getConnection()->getProperty(), 'Wohnung '.$name),
            $name,
        );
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

    private function rooms(): DeviceRooms
    {
        return $this->service(DeviceRooms::class);
    }

    private function assignments(): DeviceRoomAssignmentRepository
    {
        return $this->service(DeviceRoomAssignmentRepository::class);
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
