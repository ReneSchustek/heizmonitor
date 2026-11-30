<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Measurement;
use App\Entity\SmartHomeConnection;
use App\Enum\BackupScope;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Backup\BackupService;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\EmptiesGeneratedFiles;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Der Zustandsbefehl.
 *
 * Der Rückgabewert ist die eigentliche Auskunft. Ein Wächter im Cron liest keine
 * Tabelle; er liest 0, 1 oder 2. Eine Überwachung, die nur „läuft" und „läuft nicht" kennt,
 * meldet den stillen Stillstand nie.
 *
 * `--json` darf nicht von der Breite eines Terminals abhängen. Was ein Werkzeug
 * auswertet, ist eine Struktur und keine Tabelle.
 */
final class HealthCommandTest extends KernelTestCase
{
    use CreatesStructure;
    use EmptiesGeneratedFiles;

    /** Alles in Ordnung. */
    private const int GREEN = 0;

    /** Etwas braucht Aufmerksamkeit. */
    private const int WARNING = 1;

    /** Etwas arbeitet nicht. */
    private const int ERROR = 2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyGeneratedFiles();
    }

    public function testOnAQuietInstallationEverythingIsGreen(): void
    {
        self::bootKernel();
        // Ohne Sicherung meldet die Übersicht zu Recht einen Befund; hier geht es um den
        // Fall, in dem nichts offen ist.
        $this->service(BackupService::class)->create(BackupScope::WithoutMeasurements);

        $tester = $this->health();

        self::assertSame(self::GREEN, $tester->getStatusCode());
        self::assertStringContainsString('Datenbank', $tester->getDisplay());
        self::assertStringContainsString('Platte', $tester->getDisplay());
    }

    public function testAMissingBackupIsAWarningAndNotAFailure(): void
    {
        self::bootKernel();

        $tester = $this->health();

        // Ohne Sicherung arbeitet die Anwendung weiter — sie steht nur ohne Rückfahrkarte da.
        self::assertSame(self::WARNING, $tester->getStatusCode());
        self::assertStringContainsString('Sicherung', $tester->getDisplay());
    }

    public function testAStandstillIsAFailure(): void
    {
        self::bootKernel();
        $this->service(BackupService::class)->create(BackupScope::WithoutMeasurements);
        $this->measureAt('-3 hours');

        $tester = $this->health();

        self::assertSame(self::ERROR, $tester->getStatusCode());
        self::assertStringContainsString('Läuft der Verbraucher noch?', $tester->getDisplay());
    }

    public function testTheJsonCarriesEveryCheckAndTheOverallState(): void
    {
        self::bootKernel();
        $tester = $this->health(['--json' => true]);

        $found = json_decode($tester->getDisplay(), true, 8, \JSON_THROW_ON_ERROR);

        self::assertIsArray($found);
        self::assertArrayHasKey('status', $found);
        self::assertIsArray($found['checks']);
        self::assertCount(11, $found['checks']);
        self::assertSame('database', $found['checks'][0]['key']);
        self::assertArrayHasKey('severity', $found['checks'][0]);
    }

    /**
     * @param array<string, bool> $input
     */
    private function health(array $input = []): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:health'));
        $tester->execute($input);

        return $tester;
    }

    private function measureAt(string $offset): void
    {
        $connection = new SmartHomeConnection($this->createProperty('Haus'), 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);
        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];

        $this->service(MeasurementRepository::class)->saveAll([
            new Measurement($device, $this->service(ClockInterface::class)->now()->modify($offset), MeasurementMetric::Temperature, 21.0),
        ]);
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
