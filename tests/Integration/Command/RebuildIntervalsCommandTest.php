<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Measurement;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\HeatingIntervalRepository;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\HeatingDetector;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Die Neuberechnung der Heizintervalle von Hand.
 *
 * Sie ist der Weg nach einer Änderung am Verfahren — und der einzige, der einen ganzen
 * Zeitraum anfasst.
 */
final class RebuildIntervalsCommandTest extends KernelTestCase
{
    use CreatesStructure;

    private const string DAY = '2026-03-10';

    public function testItRebuildsARangeAndNamesTheVersion(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $this->heat($device, '08:00');

        $tester = $this->rebuild(['--from' => self::DAY, '--to' => self::DAY]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString(HeatingDetector::VERSION, $tester->getDisplay());
        self::assertStringContainsString('Ein Intervall', $tester->getDisplay());
        self::assertCount(1, $this->stored());
    }

    public function testARepeatedRunCreatesNoDuplicate(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $this->heat($device, '08:00');

        $this->rebuild(['--from' => self::DAY, '--to' => self::DAY]);
        $this->rebuild(['--from' => self::DAY, '--to' => self::DAY]);

        self::assertCount(1, $this->stored());
    }

    public function testASingleDeviceCanBeChosen(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom();
        $this->heat($device, '08:00');

        $tester = $this->rebuild(['--from' => self::DAY, '--to' => self::DAY, '--device' => (int) $device->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Wohnzimmer', $tester->getDisplay());
        self::assertCount(1, $this->stored());
    }

    public function testAnUnknownDeviceIsRefused(): void
    {
        self::bootKernel();

        $tester = $this->rebuild(['--device' => 999_999]);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('gibt es nicht', $tester->getDisplay());
    }

    public function testAReversedRangeIsRefused(): void
    {
        self::bootKernel();

        $tester = $this->rebuild(['--from' => '2026-03-12', '--to' => '2026-03-10']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
    }

    public function testWithoutAnObjectThereIsNothingToDo(): void
    {
        self::bootKernel();

        $tester = $this->rebuild([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
    }

    /**
     * @param array<string, string|int> $input
     */
    private function rebuild(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:intervals:rebuild'));
        $tester->execute($input);

        return $tester;
    }

    /**
     * @return list<object>
     */
    private function stored(): array
    {
        return $this->service(HeatingIntervalRepository::class)->findAll();
    }

    private function heat(SmartHomeDevice $device, string $start): void
    {
        $moment = new \DateTimeImmutable(self::DAY.' '.$start.':00', new \DateTimeZone('Europe/Berlin'));
        $measurements = [];

        foreach ([0.0, 60.0, 60.0, 60.0, 0.0] as $index => $valve) {
            $measurements[] = new Measurement(
                $device,
                $moment->modify(\sprintf('+%d minutes', $index * 5)),
                MeasurementMetric::Valve,
                $valve,
            );
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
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
        $this->service(DeviceRooms::class)->place($device, $room, new \DateTimeImmutable('2026-03-01', new \DateTimeZone('Europe/Berlin')));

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
