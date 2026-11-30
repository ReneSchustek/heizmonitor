<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\DailyStatisticRepository;
use App\Repository\MeasurementRepository;
use App\Repository\MonthlyStatisticRepository;
use App\Repository\PropertyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Service\MeasurementPruner;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\PruneResult;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Das Löschen abgelaufener Rohdaten.
 *
 * Der wichtigste Test ist der über die Weigerung: Ohne sie wäre die Aufbewahrungsfrist ein
 * Datenverlust mit Ankündigung.
 */
final class MeasurementPrunerTest extends KernelTestCase
{
    use CreatesStructure;

    /** Zwei Jahre alt — damit unter der Frist dieses Objekts abgelaufen. */
    private const string LONG_AGO = '-2 years';

    /** Ein Jahr. Die Anwendung bewahrt zehn Jahre auf; unter ihr liefe kein Test ab. */
    private const string ONE_YEAR = 'P1Y';

    public function testItRefusesWhenTheAggregationIsMissing(): void
    {
        self::bootKernel();
        $device = $this->deviceWithOldData();

        $result = $this->pruner()->prune($this->propertyOf($device));

        self::assertFalse($result->successful);
        self::assertSame(1, $result->missingDays);
        self::assertCount(1, $this->measurements()->findAll(), 'Es wurde nichts gelöscht.');
    }

    public function testItDeletesOnceTheAggregationExists(): void
    {
        self::bootKernel();
        $device = $this->deviceWithOldData();
        $property = $this->propertyOf($device);
        $this->aggregate($property);

        $result = $this->pruner()->prune($property);

        self::assertTrue($result->successful);
        self::assertSame(1, $result->deleted);
        self::assertSame([], $this->measurements()->findAll());
    }

    public function testTheDryRunDeletesNothingAndNamesTheNumber(): void
    {
        self::bootKernel();
        $device = $this->deviceWithOldData();
        $property = $this->propertyOf($device);
        $this->aggregate($property);

        $result = $this->pruner()->prune($property, dryRun: true);

        self::assertTrue($result->successful);
        self::assertSame(1, $result->candidates);
        self::assertSame(0, $result->deleted);
        self::assertCount(1, $this->measurements()->findAll());
    }

    public function testTheAggregatesSurviveTheDeletion(): void
    {
        self::bootKernel();
        $device = $this->deviceWithOldData();
        $property = $this->propertyOf($device);
        $this->aggregate($property);

        $this->pruner()->prune($property);

        // Der ganze Zweck der Trennung: Die Auswertung bleibt, auch wenn die Rohdaten weg
        // sind.
        self::assertNotSame([], $this->service(DailyStatisticRepository::class)->findAll());
        self::assertNotSame([], $this->service(MonthlyStatisticRepository::class)->findAll());
    }

    public function testAnUnlimitedRetentionDeletesNothing(): void
    {
        self::bootKernel();
        $device = $this->deviceWithOldData();
        $property = $this->propertyOf($device);
        $this->retain($property, Property::RETENTION_UNLIMITED);
        $this->aggregate($property);

        $result = $this->pruner()->prune($property);

        self::assertTrue($result->successful);
        self::assertSame(PruneResult::UNLIMITED, $result->note);
        self::assertCount(1, $this->measurements()->findAll());
    }

    public function testYoungDataIsLeftAlone(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeAt($device, new \DateTimeImmutable('-1 hour'));

        $result = $this->pruner()->prune($this->propertyOf($device));

        self::assertTrue($result->successful);
        self::assertSame(PruneResult::NOTHING_EXPIRED, $result->note);
        self::assertCount(1, $this->measurements()->findAll());
    }

    public function testAnOwnRetentionOfThePropertyWins(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $this->propertyOf($device);

        // Die Anwendung bewahrt zehn Jahre auf; dieses Objekt nur eines. Ein Wert von
        // vorgestern bleibt trotzdem stehen — abgelaufen ist er damit nicht.
        $this->retain($property, self::ONE_YEAR);
        $this->writeAt($device, new \DateTimeImmutable('-2 days'));

        $result = $this->pruner()->prune($property);

        self::assertSame(PruneResult::NOTHING_EXPIRED, $result->note);
    }

    public function testAPropertyWithoutMeasurementsHasNothingToDo(): void
    {
        self::bootKernel();
        $device = $this->device();

        $result = $this->pruner()->prune($this->propertyOf($device));

        self::assertTrue($result->successful);
        self::assertSame(PruneResult::NOTHING_EXPIRED, $result->note);
    }

    private function aggregate(Property $property): void
    {
        $day = new \DateTimeImmutable(self::LONG_AGO);

        $this->service(Aggregation::class)->daily($property, $day);
        $this->service(Aggregation::class)->monthly($property, $day);
    }

    private function deviceWithOldData(): SmartHomeDevice
    {
        $device = $this->device();
        $this->retain($this->propertyOf($device), self::ONE_YEAR);
        $this->writeAt($device, new \DateTimeImmutable(self::LONG_AGO));

        return $device;
    }

    private function retain(Property $property, ?string $retention): void
    {
        $property->setRetention($retention);
        $this->service(PropertyRepository::class)->save($property);
    }

    private function writeAt(SmartHomeDevice $device, \DateTimeImmutable $moment): void
    {
        $this->measurements()->saveAll([
            new Measurement($device, $moment, MeasurementMetric::Temperature, 20.0),
        ]);
    }

    private function propertyOf(SmartHomeDevice $device): Property
    {
        return $device->getConnection()->getProperty();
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

    private function pruner(): MeasurementPruner
    {
        return $this->service(MeasurementPruner::class);
    }

    private function measurements(): MeasurementRepository
    {
        return $this->service(MeasurementRepository::class);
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
