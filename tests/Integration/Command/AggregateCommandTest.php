<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Measurement;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\DailyStatisticRepository;
use App\Repository\MeasurementRepository;
use App\Repository\MonthlyStatisticRepository;
use App\Repository\PropertyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Die Verdichtung von Hand.
 *
 * Sie ist der Weg, einen vergessenen oder falsch gerechneten Zeitraum neu zu rechnen —
 * solange die Rohdaten noch da sind.
 */
final class AggregateCommandTest extends KernelTestCase
{
    use CreatesStructure;

    public function testWithoutADateItAggregatesYesterday(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeAt($device, 'yesterday 12:00');

        $tester = $this->aggregate([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('1 Tage verdichtet', $tester->getDisplay());
        self::assertNotSame([], $this->days()->findAll());
    }

    public function testARangeIsRecalculatedDayByDay(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeAt($device, '2026-03-10 12:00');
        $this->writeAt($device, '2026-03-12 12:00');

        $tester = $this->aggregate(['--from' => '2026-03-10', '--to' => '2026-03-12']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('3 Tage verdichtet', $tester->getDisplay());
        // Zwei Tage mit Werten, einer ohne — der leere Tag bekommt keine Zeile mit Nullen.
        self::assertCount(2, $this->days()->findAll());
    }

    public function testTheMonthlyValuesFollowFromTheDailyOnes(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeAt($device, '2026-03-10 12:00');

        $this->aggregate(['--from' => '2026-03-10']);

        self::assertNotSame([], $this->service(MonthlyStatisticRepository::class)->findAll());
    }

    public function testAReversedRangeIsRefusedInsteadOfSilentlyDoingNothing(): void
    {
        self::bootKernel();
        $this->device();

        $tester = $this->aggregate(['--from' => '2026-03-12', '--to' => '2026-03-10']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertSame([], $this->days()->findAll());
    }

    public function testADateInTheWrongFormatIsNamedAsSuch(): void
    {
        self::bootKernel();

        $this->expectException(\InvalidArgumentException::class);

        $this->aggregate(['--from' => '10.03.2026']);
    }

    public function testWithoutAnObjectThereIsNothingToAggregate(): void
    {
        self::bootKernel();

        $tester = $this->aggregate([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
    }

    public function testADeactivatedObjectIsLeftOut(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeAt($device, 'yesterday 12:00');
        $property = $device->getConnection()->getProperty();
        $property->setActive(false);
        $this->service(PropertyRepository::class)->save($property);

        $tester = $this->aggregate([]);

        // Ein abgeschaltetes Objekt misst nicht mehr; für es zu rechnen wäre Arbeit ohne
        // Gegenstand.
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
        self::assertSame([], $this->days()->findAll());
    }

    /**
     * @param array<string, string> $input
     */
    private function aggregate(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:aggregate'));
        $tester->execute($input);

        return $tester;
    }

    private function writeAt(SmartHomeDevice $device, string $moment): void
    {
        $this->service(MeasurementRepository::class)->saveAll([
            new Measurement(
                $device,
                // Von derselben Uhr aus gerechnet wie der Befehl: „gestern" ist sonst um
                // Mitternacht für beide ein anderer Tag.
                $this->service(ClockInterface::class)->now()->setTimezone(new \DateTimeZone('Europe/Berlin'))->modify($moment),
                MeasurementMetric::Temperature,
                20.0,
            ),
        ]);
    }

    private function days(): DailyStatisticRepository
    {
        return $this->service(DailyStatisticRepository::class);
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
