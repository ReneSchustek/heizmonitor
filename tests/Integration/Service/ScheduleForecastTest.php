<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\ScheduleEntry;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\DayPattern;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\HeatingScheduleRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Service\ScheduleForecast;
use App\Service\SchedulePlan;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Die Vorschau auf die nächsten Stunden.
 *
 * Ohne sie merkt niemand, dass sich zwei Pläne widersprechen. Ein Plan für das Objekt
 * und einer für ein Zimmer sehen einzeln beide richtig aus; erst nebeneinander ist zu
 * sehen, dass der eine den anderen an jedem Gerät schlägt.
 */
final class ScheduleForecastTest extends KernelTestCase
{
    use CreatesStructure;

    public function testTheUpcomingPointsAreInOrder(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();

        $this->schedule($property, ['22:00' => 17.0, '06:00' => 21.0]);

        $points = $this->forecast('2026-03-02 05:00:00')->upcoming($property);

        self::assertCount(2, $points);
        self::assertSame(21.0, $points[0]->celsius);
        self::assertSame(17.0, $points[1]->celsius);
        self::assertSame([$device->getId()], array_map(static fn ($d): ?int => $d->getId(), $points[0]->devices));
    }

    public function testAnOverruledScheduleIsNamedAndNotHidden(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();

        $this->schedule($property, ['06:00' => 21.0], 'Objekt');
        $forDevice = $this->schedule($property, ['07:00' => 18.0], 'Gerät');
        $forDevice->setDevice($device);
        $this->schedules()->save($forDevice);

        $points = $this->forecast('2026-03-02 05:00:00')->upcoming($property);

        self::assertCount(2, $points);
        // Wer seinen Plan in der Liste sucht und nicht findet, hält die Vorschau für kaputt.
        self::assertTrue($points[0]->isOverruled());
        self::assertFalse($points[1]->isOverruled());
    }

    public function testAPausedScheduleDoesNotAppear(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();

        $schedule = $this->schedule($property, ['06:00' => 21.0]);
        $schedule->setActive(false);
        $this->schedules()->save($schedule);

        self::assertSame([], $this->forecast('2026-03-02 05:00:00')->upcoming($property));
    }

    public function testTheScheduleOfARoomIsTheOneOfItsDevices(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');
        $device->setRoom($room);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        $schedule = $this->schedule($property, ['06:00' => 21.0], 'Zimmer');
        $schedule->setRoom($room);
        $this->schedules()->save($schedule);

        self::assertSame($schedule, $this->forecast('2026-03-02 05:00:00')->forRoom($property, $room));
    }

    public function testARoomWithoutASingleScheduleSaysNothing(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');
        $device->setRoom($room);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        // Kein Plan trifft zu: Einen zu nennen wäre eine Auskunft, die es nicht gibt.
        self::assertNull($this->forecast('2026-03-02 05:00:00')->forRoom($property, $room));
    }

    public function testARoomWithTwoDifferentSchedulesHasNoCommonOne(): void
    {
        self::bootKernel();
        $first = $this->device();
        $property = $first->getConnection()->getProperty();
        $second = $this->service(DeviceDiscovery::class)->adopt($first->getConnection(), ['fake-2' => null])[0];

        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');
        $first->setRoom($room);
        $second->setRoom($room);
        $devices = $this->service(SmartHomeDeviceRepository::class);
        $devices->save($first);
        $devices->save($second);

        $this->schedule($property, ['06:00' => 21.0], 'Objekt');
        $forDevice = $this->schedule($property, ['07:00' => 18.0], 'Gerät');
        $forDevice->setDevice($first);
        $this->schedules()->save($forDevice);

        // Einen der beiden zu nennen wäre für das andere Gerät falsch.
        self::assertNull($this->forecast('2026-03-02 05:00:00')->forRoom($property, $room));
    }

    public function testARoomWithoutADeviceHasNoSchedule(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Abstellkammer');

        self::assertNull($this->forecast('2026-03-02 05:00:00')->forRoom($property, $room));
    }

    private function forecast(string $moment): ScheduleForecast
    {
        return new ScheduleForecast(
            $this->schedules(),
            $this->service(SmartHomeDeviceRepository::class),
            $this->service(SchedulePlan::class),
            new MockClock(new \DateTimeImmutable($moment, new \DateTimeZone('Europe/Berlin'))),
        );
    }

    /**
     * @param array<string, float> $points
     */
    private function schedule(Property $property, array $points, string $name = 'Plan'): HeatingSchedule
    {
        $schedule = new HeatingSchedule($property, $name);

        foreach ($points as $time => $celsius) {
            $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, $time, $celsius));
        }

        $this->schedules()->save($schedule);

        return $schedule;
    }

    private function schedules(): HeatingScheduleRepository
    {
        return $this->service(HeatingScheduleRepository::class);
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
