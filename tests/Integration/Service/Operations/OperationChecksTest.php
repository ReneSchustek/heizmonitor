<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Operations;

use App\Entity\Anomaly;
use App\Entity\Measurement;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\Enum\BackupScope;
use App\Enum\FindingSeverity;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\AnomalyRepository;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\AnomalyScan;
use App\Service\Backup\BackupService;
use App\Service\DeviceDiscovery;
use App\Service\Operations\BackupCheck;
use App\Service\Operations\CollectionCheck;
use App\Service\Operations\ConnectionsCheck;
use App\Service\Operations\DatabaseCheck;
use App\Service\Operations\OperationsOverview;
use App\Service\SettingService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\EmptiesGeneratedFiles;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Prüfungen der Betriebsübersicht gegen eine echte Datenbank.
 *
 * Die wichtigste Zusage steht in der Prüfung zum Stillstand. Ein angehaltener Verbraucher
 * muss innerhalb von zwei Takten auffallen — sonst zeigt die Oberfläche wochenlang die
 * letzten Werte, und die Lücke fällt erst auf, wenn sie gebraucht wird.
 *
 * Ohne Anlage ist nichts kaputt. Eine frische Installation hat keine Verbindung und
 * keinen Messwert; das ist der Zustand vor dem Anfang und kein Störfall.
 */
final class OperationChecksTest extends KernelTestCase
{
    use CreatesStructure;
    use EmptiesGeneratedFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyGeneratedFiles();
    }

    public function testTheDatabaseAnswersAndNamesItsSize(): void
    {
        self::bootKernel();
        $reading = $this->service(DatabaseCheck::class)->inspect();

        self::assertSame(FindingSeverity::Normal, $reading->severity);
        self::assertStringEndsWith('ms', $reading->headline);
        self::assertSame('0', $reading->details['operations.database.pending']);
        self::assertNotSame('—', $reading->details['operations.database.size']);
    }

    public function testWithoutAConnectionNothingIsBroken(): void
    {
        self::bootKernel();

        self::assertSame(FindingSeverity::Info, $this->service(ConnectionsCheck::class)->inspect()->severity);
        self::assertSame(FindingSeverity::Info, $this->service(CollectionCheck::class)->inspect()->severity);
    }

    public function testAFailingConnectionIsCountedAndNamed(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $connection->failed('Die Anlage antwortet nicht.', 1);
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $reading = $this->service(ConnectionsCheck::class)->inspect();

        // Eine von einer: Alle Anlagen gestört ist mehr als eine von dreien.
        self::assertSame(FindingSeverity::Critical, $reading->severity);
        self::assertSame('0/1', $reading->headline);
        self::assertSame('operations.connections.failing', $reading->note);
    }

    public function testAFreshMeasurementIsNoStandstill(): void
    {
        self::bootKernel();
        $this->measureAt('-1 minute');

        $reading = $this->service(CollectionCheck::class)->inspect();

        self::assertSame(FindingSeverity::Normal, $reading->severity);
        self::assertNull($reading->note);
    }

    public function testAfterTwoMissedCyclesTheStandstillIsNamed(): void
    {
        self::bootKernel();
        $this->service(SettingService::class)->set(CollectionCheck::MISSED, '2', null);
        // Der Takt steht auf fünf Minuten; nach elf sind zwei Takte vorbei.
        $this->measureAt('-11 minutes');

        $reading = $this->service(CollectionCheck::class)->inspect();

        self::assertTrue($reading->needsAttention());
        self::assertSame('operations.collection.stalled', $reading->note);
        self::assertSame('5 min', $reading->details['operations.collection.expected']);
    }

    public function testALongStandstillWeighsHeavier(): void
    {
        self::bootKernel();
        $this->measureAt('-3 hours');

        self::assertSame(FindingSeverity::Critical, $this->service(CollectionCheck::class)->inspect()->severity);
    }

    public function testWithoutABackupTheOverviewSaysSo(): void
    {
        self::bootKernel();
        $reading = $this->service(BackupCheck::class)->inspect();

        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        self::assertSame('operations.backup.none', $reading->note);
    }

    public function testAFreshBackupIsCounted(): void
    {
        self::bootKernel();
        $this->service(BackupService::class)->create(BackupScope::WithoutMeasurements);

        $reading = $this->service(BackupCheck::class)->inspect();

        self::assertSame(FindingSeverity::Normal, $reading->severity);
        self::assertSame('0 Tage', $reading->headline);
    }

    public function testAStandstillBecomesAnAnomalyAndThusAWayToANotification(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);
        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(MeasurementRepository::class)->saveAll([
            new Measurement($device, $this->now()->modify('-3 hours'), MeasurementMetric::Temperature, 21.0),
        ]);

        // Der Prüflauf der Auffälligkeiten läuft in einem anderen Prozess als die Erfassung:
        // Ein Wächter, der mit dem Überwachten stirbt, ist keiner.
        $this->service(AnomalyScan::class)->run($property);

        $kinds = array_map(
            static fn (Anomaly $anomaly): AnomalyKind => $anomaly->getKind(),
            $this->service(AnomalyRepository::class)->findAll(),
        );

        self::assertContains(AnomalyKind::CollectionStalled, $kinds);
    }

    public function testTheOverviewShowsEveryArea(): void
    {
        self::bootKernel();
        $readings = $this->service(OperationsOverview::class)->readings();

        // Die Bereiche stehen namentlich und in fester Reihenfolge. Eine bloße Anzahl
        // ließe eine neue Prüfung durchgehen, ohne dass jemand sie hier benennt.
        self::assertSame([
            'database',
            'connections',
            'collection',
            'aggregation',
            'queue',
            'control',
            'notification',
            'backup',
            'disk',
            'locale_data',
            'text_recognition',
        ], array_map(static fn ($reading): string => $reading->key, $readings));
    }

    private function connection(): SmartHomeConnection
    {
        $connection = new SmartHomeConnection($this->createProperty('Haus'), 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function measureAt(string $offset): void
    {
        $device = $this->device();
        $this->service(MeasurementRepository::class)->saveAll([
            new Measurement($device, $this->now()->modify($offset), MeasurementMetric::Temperature, 21.0),
        ]);
    }

    private function device(): SmartHomeDevice
    {
        return $this->service(DeviceDiscovery::class)->adopt($this->connection(), ['fake-1' => null])[0];
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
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
