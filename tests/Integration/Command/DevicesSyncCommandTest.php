<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\SmartHomeConnection;
use App\Enum\Capability;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Exception\NotReachableException;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Der Abgleich von Hand.
 *
 * Gelöscht wird nie, und ein Teilfehler bleibt ein Teilfehler. Beides ist der Grund,
 * warum es diesen Befehl gibt — geprüft wird deshalb vor allem, was er nicht tut.
 */
final class DevicesSyncCommandTest extends KernelTestCase
{
    use CreatesStructure;

    public function testWithoutAConnectionItSaysSo(): void
    {
        self::bootKernel();

        $tester = $this->sync();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('keine Verbindung', $tester->getDisplay());
    }

    public function testAnUnknownConnectionIsNoConnection(): void
    {
        self::bootKernel();
        $this->prepared();

        $tester = $this->sync(['connection' => 999999]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('keine Verbindung', $tester->getDisplay());
    }

    public function testAnUnchangedInstallationHasNothingToReport(): void
    {
        self::bootKernel();
        $connection = $this->prepared();

        // Nur das eine übernommene Gerät steht in der Anlage: Dann gibt es nichts zu melden.
        $this->landscapeOf('Wohnzimmer');

        $tester = $this->sync(['connection' => (int) $connection->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Nichts zu melden', $tester->getDisplay());
    }

    public function testANewDeviceIsFoundButNotAdopted(): void
    {
        self::bootKernel();
        $connection = $this->prepared();

        $tester = $this->sync();

        // Gefunden heißt nicht übernommen: Wer alles übernimmt, füllt die Messwerte mit
        // Zahlen, die keiner ansieht.
        self::assertStringContainsString('Neu gefunden', $tester->getDisplay());
        self::assertCount(1, $this->service(SmartHomeDeviceRepository::class)->findFor($connection));
    }

    public function testARenameAtThePlantIsOnlyReported(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $this->landscape('Wohnzimmer neu');

        $tester = $this->sync(['connection' => (int) $connection->getId()]);

        self::assertStringContainsString('umbenannt', $tester->getDisplay());
        // Wie das Gerät heißt, hat jemand entschieden — das bleibt so, bis er es ändert.
        self::assertSame('Wohnzimmer', $this->service(SmartHomeDeviceRepository::class)->findFor($connection)[0]->getName());
    }

    public function testADeviceThatDisappearsIsKept(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $this->service(FakeSmartHomeProvider::class)->useLandscape([]);

        $tester = $this->sync(['connection' => (int) $connection->getId()]);

        self::assertStringContainsString('Nicht mehr gemeldet', $tester->getDisplay());
        // Leere Batterie, Tausch oder Abmeldung sehen von außen gleich aus. Ein
        // selbsttätiges Löschen nähme beim ersten Fall eine Messreihe mit.
        self::assertCount(1, $this->service(SmartHomeDeviceRepository::class)->findFor($connection));
    }

    public function testAChangedCapabilityIsTakenOver(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $this->landscape('Wohnzimmer', [Capability::TemperatureRead, Capability::TemperatureTarget]);

        $tester = $this->sync(['connection' => (int) $connection->getId()]);

        self::assertStringContainsString('Fähigkeiten geändert', $tester->getDisplay());

        // Was ein Gerät kann, bestimmt das Gerät: Dagegen zu entscheiden hieße,
        // Steuerbefehle ins Leere zu schicken.
        $capabilities = $this->service(SmartHomeDeviceRepository::class)->findFor($connection)[0]->capabilities();

        self::assertNotContains(Capability::TemperatureWrite, $capabilities);
    }

    public function testAnUnreachablePlantIsReportedAsPartialFailure(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $this->service(FakeSmartHomeProvider::class)->failWith(new NotReachableException('Kein Weg dorthin.'));

        $tester = $this->sync(['connection' => (int) $connection->getId()]);

        // Kein pauschales „fertig": Die Zahl der gescheiterten Verbindungen steht dabei.
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('1 von 1', $tester->getDisplay());
    }

    /**
     * Eine Verbindung mit genau einem übernommenen Gerät.
     */
    private function prepared(): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);
        $this->landscape('Wohnzimmer');
        $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null]);

        // Ein zweites Gerät, das die Anlage meldet und das niemand übernommen hat.
        $this->landscape('Wohnzimmer');

        return $connection;
    }

    /**
     * Eine Anlage mit genau einem Gerät — dem übernommenen.
     */
    private function landscapeOf(string $name): void
    {
        $this->service(FakeSmartHomeProvider::class)->useLandscape([$this->deviceEntry('fake-1', $name)]);
    }

    /**
     * @param list<Capability> $capabilities
     */
    private function landscape(string $name, ?array $capabilities = null): void
    {
        $capabilities ??= [
            Capability::TemperatureRead,
            Capability::TemperatureTarget,
            Capability::TemperatureWrite,
            Capability::ValveRead,
            Capability::BatteryRead,
            Capability::ModeRead,
            Capability::ModeWrite,
        ];

        $this->service(FakeSmartHomeProvider::class)->useLandscape([
            $this->deviceEntry('fake-1', $name, $capabilities),
            $this->deviceEntry('fake-2', 'Küche', $capabilities),
        ]);
    }

    /**
     * @param ?list<Capability> $capabilities
     *
     * @return array{id: string, name: string, model: string, base: float, capabilities: list<Capability>, unknown: list<string>}
     */
    private function deviceEntry(string $externalId, string $name, ?array $capabilities = null): array
    {
        return [
            'id' => $externalId,
            'name' => $name,
            'model' => 'Attrappe Thermostat',
            'base' => 21.0,
            'capabilities' => $capabilities ?? [
                Capability::TemperatureRead,
                Capability::TemperatureTarget,
                Capability::TemperatureWrite,
                Capability::ValveRead,
                Capability::BatteryRead,
                Capability::ModeRead,
                Capability::ModeWrite,
            ],
            'unknown' => [],
        ];
    }

    /**
     * @param array<string, int> $input
     */
    private function sync(array $input = []): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:devices:sync'));
        $tester->execute($input);

        return $tester;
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
