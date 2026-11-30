<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\MeasurementRepository;
use App\Repository\PropertyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Der Löschlauf von Hand.
 *
 * Der Probelauf und die Weigerung sind der Grund, warum es diesen Befehl gibt. Wer
 * Rohdaten löscht, soll vorher sehen, wie viele es sind — und nichts löschen können, was
 * nicht verdichtet ist.
 */
final class PruneMeasurementsCommandTest extends KernelTestCase
{
    use CreatesStructure;

    /** Zwei Jahre alt, damit die Messung die Frist von einem Jahr überschreitet. */
    private const string LONG_AGO = '-2 years';

    /**
     * Ein Jahr. Die Anwendung bewahrt standardmäßig zehn Jahre auf; mit dieser Vorgabe
     * liefe im Test nichts ab.
     */
    private const string ONE_YEAR = 'P1Y';

    public function testTheDryRunNamesTheNumberAndDeletesNothing(): void
    {
        self::bootKernel();
        $this->aggregatedOldData();

        $tester = $this->prune(['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('würde gelöscht', $tester->getDisplay());
        self::assertCount(1, $this->measurements()->findAll());
    }

    public function testItDeletesWhatIsExpiredAndAggregated(): void
    {
        self::bootKernel();
        $this->aggregatedOldData();

        $tester = $this->prune([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('wurde gelöscht', $tester->getDisplay());
        self::assertSame([], $this->measurements()->findAll());
    }

    public function testAMissingAggregationIsReportedAsAFailureAndDeletesNothing(): void
    {
        self::bootKernel();
        $this->oldData();

        $tester = $this->prune([]);

        // Kein pauschales „fertig": Der Befehl endet mit einem Fehler, damit der nächtliche
        // Lauf ihn meldet, statt ihn zu verschlucken.
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Erst verdichten', $tester->getDisplay());
        self::assertCount(1, $this->measurements()->findAll());
    }

    public function testAnUnlimitedRetentionSaysSoInsteadOfDeleting(): void
    {
        self::bootKernel();
        $device = $this->aggregatedOldData();
        $property = $device->getConnection()->getProperty();
        $property->setRetention(Property::RETENTION_UNLIMITED);
        $this->service(PropertyRepository::class)->save($property);

        $tester = $this->prune([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Unbegrenzte Aufbewahrung', $tester->getDisplay());
        self::assertCount(1, $this->measurements()->findAll());
    }

    public function testWithoutAnObjectThereIsNothingToDelete(): void
    {
        self::bootKernel();

        $tester = $this->prune([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
    }

    /**
     * @param array<string, bool> $input
     */
    private function prune(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:measurements:prune'));
        $tester->execute($input);

        return $tester;
    }

    private function aggregatedOldData(): SmartHomeDevice
    {
        $device = $this->oldData();
        $property = $device->getConnection()->getProperty();
        $day = new \DateTimeImmutable(self::LONG_AGO);

        $this->service(Aggregation::class)->daily($property, $day);
        $this->service(Aggregation::class)->monthly($property, $day);

        return $device;
    }

    private function oldData(): SmartHomeDevice
    {
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $property->setRetention(self::ONE_YEAR);
        $this->service(PropertyRepository::class)->save($property);

        $this->measurements()->saveAll([
            new Measurement($device, new \DateTimeImmutable(self::LONG_AGO), MeasurementMetric::Temperature, 20.0),
        ]);

        return $device;
    }

    private function measurements(): MeasurementRepository
    {
        return $this->service(MeasurementRepository::class);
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
