<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\DeviceGroup;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Port\Exception\NotReachableException;
use App\Repository\DeviceGroupRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ControlPlanner;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\ExcludedDevice;
use App\ValueObject\PlannedChange;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Vorschau einer Steueraktion über mehrere Geräte.
 *
 * Das Leitbeispiel steht im ersten Test: „+1 °C" auf Räume mit verschiedenen
 * Sollwerten hebt jeden um ein Grad — und setzt sie nicht alle auf denselben Wert.
 */
final class ControlPlannerTest extends KernelTestCase
{
    use CreatesStructure;

    public function testARelativeChangeLiftsEachRoomByItself(): void
    {
        self::bootKernel();
        $property = $this->propertyWithThreeRooms();

        // Sollwerte in der Attrappe: 21, 19 und 22 Grad.
        $this->setTargets(['fake-1' => 21.0, 'fake-2' => 19.0, 'fake-3' => 22.0]);
        $devices = $this->service(SmartHomeDeviceRepository::class)->findForProperty($property);

        $plan = $this->planner()->relative($property, $devices, 1.0);

        self::assertCount(3, $plan->changes);
        // Je Gerät ein Grad mehr — und nicht alle auf denselben Wert.
        self::assertSame(
            ['fake-1' => 22.0, 'fake-2' => 20.0, 'fake-3' => 23.0],
            $this->targetsOf($plan->changes),
        );
    }

    public function testAnAbsoluteValuePutsThemAllOnTheSameNumber(): void
    {
        self::bootKernel();
        $property = $this->propertyWithThreeRooms();
        $this->setTargets(['fake-1' => 21.0, 'fake-2' => 19.0, 'fake-3' => 22.0]);
        $devices = $this->service(SmartHomeDeviceRepository::class)->findForProperty($property);

        $plan = $this->planner()->absolute($property, $devices, 20.0);

        self::assertSame(
            ['fake-1' => 20.0, 'fake-2' => 20.0, 'fake-3' => 20.0],
            $this->targetsOf($plan->changes),
        );
    }

    public function testADeviceWithoutTheCapabilityIsNamedAndNotSilentlyDropped(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $connection = $this->connection($property);
        $socket = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-4' => null])[0];

        $plan = $this->planner()->relative($property, [$socket], 1.0);

        self::assertSame([], $plan->changes);
        self::assertCount(1, $plan->excluded);
        self::assertSame('control.refused.capability', $plan->excluded[0]->reason);
        self::assertFalse($plan->isExecutable());
    }

    public function testAnUnreachableSystemPutsItsDevicesAside(): void
    {
        self::bootKernel();
        $property = $this->propertyWithThreeRooms();
        $devices = $this->service(SmartHomeDeviceRepository::class)->findForProperty($property);
        $this->service(FakeSmartHomeProvider::class)->failWith(new NotReachableException('Kein Weg dorthin.'));

        $plan = $this->planner()->relative($property, $devices, 1.0);

        // Mit einem alten Wert weiterzurechnen wäre eine Behauptung über den Augenblick.
        self::assertSame([], $plan->changes);
        self::assertCount(3, $plan->excluded);
        self::assertSame(
            ['control.refused.unreadable'],
            array_values(array_unique(array_map(static fn (ExcludedDevice $entry): string => $entry->reason, $plan->excluded))),
        );
    }

    public function testTheUpperLimitIsShownInThePreview(): void
    {
        self::bootKernel();
        $property = $this->propertyWithThreeRooms();
        $this->setTargets(['fake-1' => 28.0]);
        $device = $this->deviceWith($property, 'fake-1');

        $plan = $this->planner()->relative($property, [$device], 1.0);

        self::assertTrue($plan->changes[0]->target->limited);
        self::assertFalse($plan->changes[0]->changes());
        // Ausführbar bleibt es: Wer es drückt, bekommt, was dasteht.
        self::assertTrue($plan->isExecutable());
    }

    public function testAnAbsoluteValueOutsideTheRangeIsExcludedAndNotRounded(): void
    {
        self::bootKernel();
        $property = $this->propertyWithThreeRooms();
        $device = $this->deviceWith($property, 'fake-1');

        $plan = $this->planner()->absolute($property, [$device], 35.0);

        self::assertSame([], $plan->changes);
        self::assertSame('control.refused.out_of_range', $plan->excluded[0]->reason);
    }

    public function testADeviceChosenTwiceIsAddressedOnce(): void
    {
        self::bootKernel();
        $property = $this->propertyWithThreeRooms();
        $device = $this->deviceWith($property, 'fake-1');
        $room = $device->getRoom();
        self::assertInstanceOf(Room::class, $room);

        $group = new DeviceGroup($property, 'Erdgeschoss');
        $group->addRoom($room);
        $group->addDevice($device);
        $this->service(DeviceGroupRepository::class)->save($group);

        // Über Raum, über Gerät und über die Gruppe — trotzdem genau einmal.
        $devices = $this->planner()->devicesOf([$room], [$device], [$group]);

        self::assertCount(1, $devices);
    }

    public function testAGroupWithARoomPicksUpANewThermostat(): void
    {
        self::bootKernel();
        $property = $this->propertyWithThreeRooms();
        $first = $this->deviceWith($property, 'fake-1');
        $room = $first->getRoom();
        self::assertInstanceOf(Room::class, $room);

        $group = new DeviceGroup($property, 'Wohnzimmer');
        $group->addRoom($room);
        $this->service(DeviceGroupRepository::class)->save($group);

        self::assertCount(1, $this->planner()->devicesOf([], [], [$group]));

        // Ein zweites Thermostat zieht in denselben Raum — ohne dass jemand die Gruppe
        // nachpflegt.
        $second = $this->deviceWith($property, 'fake-2');
        $this->service(DeviceRooms::class)->place($second, $room);

        self::assertCount(2, $this->planner()->devicesOf([], [], [$group]));
    }

    /**
     * Die geplanten Werte je Gerät — nach Kennung, nicht nach Reihenfolge: Die Reihenfolge
     * der Geräte ist eine Frage der Sortierung und keine Aussage der Vorschau.
     *
     * @param list<PlannedChange> $changes
     *
     * @return array<string, float>
     */
    private function targetsOf(array $changes): array
    {
        $targets = [];

        foreach ($changes as $change) {
            $targets[$change->device->getExternalId()] = round($change->target->value, 1);
        }

        ksort($targets);

        return $targets;
    }

    /**
     * @param array<string, float> $targets
     */
    private function setTargets(array $targets): void
    {
        $provider = $this->service(FakeSmartHomeProvider::class);

        foreach ($targets as $externalId => $celsius) {
            $provider->execute(new ControlAction($externalId, Capability::TemperatureWrite, $celsius, 'Vorbereitung'));
        }
    }

    private function deviceWith(Property $property, string $externalId): SmartHomeDevice
    {
        foreach ($this->service(SmartHomeDeviceRepository::class)->findForProperty($property) as $device) {
            if ($device->getExternalId() === $externalId) {
                return $device;
            }
        }

        self::fail(\sprintf('Kein Gerät "%s".', $externalId));
    }

    private function propertyWithThreeRooms(): Property
    {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $connection = $this->connection($property);

        foreach (['fake-1' => 'Wohnzimmer', 'fake-2' => 'Schlafzimmer', 'fake-3' => 'Bad'] as $externalId => $name) {
            $room = $this->createRoom($unit, $name);
            $device = $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
            $this->service(DeviceRooms::class)->place($device, $room);
        }

        return $property;
    }

    private function connection(Property $property): SmartHomeConnection
    {
        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function planner(): ControlPlanner
    {
        return $this->service(ControlPlanner::class);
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
