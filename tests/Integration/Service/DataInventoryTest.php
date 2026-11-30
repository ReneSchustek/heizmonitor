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
use App\Repository\PropertyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Aggregation;
use App\Service\DataInventory;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Die Auskunft über den Datenbestand.
 *
 * Die Warnung über die stehengebliebene Verdichtung ist der Kern. Sie ist die einzige
 * Stelle, an der ein ausgefallener Verbraucher auffällt, bevor die Rohdaten ablaufen.
 */
final class DataInventoryTest extends KernelTestCase
{
    use CreatesStructure;

    private const string DAY = '2026-03-10';

    public function testItCountsTheMeasurementsAndNamesTheirSpan(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, ['08:00', '09:00', '10:00']);

        $stock = $this->inventory()->of($this->propertyOf($device));

        self::assertSame(3, $stock->measurements);
        self::assertSame(self::DAY.' 08:00', $stock->oldest?->setTimezone($this->zone())->format('Y-m-d H:i'));
        self::assertSame(self::DAY.' 10:00', $stock->newest?->setTimezone($this->zone())->format('Y-m-d H:i'));
        self::assertFalse($stock->isEmpty());
    }

    public function testAnObjectWithoutMeasurementsSaysSoInsteadOfShowingZeroes(): void
    {
        self::bootKernel();
        $device = $this->device();

        $stock = $this->inventory()->of($this->propertyOf($device));

        self::assertTrue($stock->isEmpty());
        self::assertNull($stock->oldest);
        self::assertNull($stock->newest);
        self::assertNull($stock->lastAggregation);
    }

    public function testTheMeasurementsOfAnotherObjectAreNotCounted(): void
    {
        self::bootKernel();
        $mine = $this->device();
        $other = $this->device('Zweites Haus');
        $this->writeDay($other, ['08:00', '09:00']);

        $stock = $this->inventory()->of($this->propertyOf($mine));

        self::assertSame(0, $stock->measurements);
    }

    public function testOldDataThatWasNeverAggregatedIsOverdue(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, ['08:00']);

        self::assertTrue($this->inventory()->of($this->propertyOf($device))->aggregationStale);
    }

    public function testAFreshAggregationIsNotOverdue(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, ['08:00']);
        $property = $this->propertyOf($device);
        $this->aggregate($property);

        $stock = $this->inventory()->of($property);

        self::assertNotNull($stock->lastAggregation);
        self::assertFalse($stock->aggregationStale);
    }

    public function testAnAggregationOlderThanADayIsReportedAsOverdue(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, ['08:00']);
        $property = $this->propertyOf($device);
        $this->aggregate($property);

        // Zwei Tage später gesehen: Der Verbraucher hätte zweimal laufen müssen.
        $stock = $this->inventory(new MockClock(new \DateTimeImmutable('+2 days')))->of($property);

        self::assertTrue($stock->aggregationStale);
    }

    public function testTheAggregationOfAnotherObjectDoesNotCountAsThisOne(): void
    {
        self::bootKernel();
        $mine = $this->device();
        $other = $this->device('Zweites Haus');
        $this->writeDay($other, ['08:00']);
        $this->aggregate($this->propertyOf($other));

        // Ein zweites Objekt, das nachts durchläuft, verdeckt sonst, dass für dieses seit
        // Wochen nichts mehr entsteht.
        self::assertNull($this->inventory()->of($this->propertyOf($mine))->lastAggregation);
    }

    public function testTheNextPruneIsTheComingNightlyRun(): void
    {
        self::bootKernel();
        $device = $this->device();

        $before = $this->inventory(new MockClock('2026-03-10 01:00:00'))->of($this->propertyOf($device));
        $after = $this->inventory(new MockClock('2026-03-10 05:00:00'))->of($this->propertyOf($device));

        self::assertSame('2026-03-10 03:45', $before->nextPrune?->format('Y-m-d H:i'));
        self::assertSame('2026-03-11 03:45', $after->nextPrune?->format('Y-m-d H:i'));
    }

    public function testAnUnlimitedRetentionHasNoNextPrune(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $this->propertyOf($device);
        $property->setRetention(Property::RETENTION_UNLIMITED);
        $this->service(PropertyRepository::class)->save($property);

        // Der Lauf käme zwar, hätte aber nichts zu tun. Eine Uhrzeit anzuzeigen ließe ihn
        // wie eine bevorstehende Löschung aussehen.
        self::assertNull($this->inventory()->of($property)->nextPrune);
    }

    public function testTheOccupiedSpaceIsMeasuredAndNotEstimated(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->writeDay($device, ['08:00']);

        $stock = $this->inventory()->of($this->propertyOf($device));

        // Die Tabelle belegt mit ihren Indizes immer etwas — die Zahl kommt aus der
        // Datenbank und nicht aus einer Hochrechnung über die Zeilenzahl.
        self::assertGreaterThan(0, $stock->bytes);
        self::assertSame(round($stock->bytes / 1024 / 1024, 1), $stock->megabytes());
    }

    private function inventory(?ClockInterface $clock = null): DataInventory
    {
        return new DataInventory(
            $this->service(Connection::class),
            $this->service(DailyStatisticRepository::class),
            $clock ?? $this->service(ClockInterface::class),
        );
    }

    private function aggregate(Property $property): void
    {
        $this->service(Aggregation::class)->daily($property, new \DateTimeImmutable(self::DAY));
    }

    /**
     * @param list<string> $times
     */
    private function writeDay(SmartHomeDevice $device, array $times): void
    {
        $measurements = [];

        foreach ($times as $time) {
            $measurements[] = new Measurement(
                $device,
                new \DateTimeImmutable(self::DAY.' '.$time, $this->zone()),
                MeasurementMetric::Temperature,
                20.0,
            );
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function zone(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }

    private function propertyOf(SmartHomeDevice $device): Property
    {
        return $device->getConnection()->getProperty();
    }

    private function device(string $propertyName = 'Haus'): SmartHomeDevice
    {
        $connection = new SmartHomeConnection(
            $this->createProperty($propertyName),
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
