<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\DeviceState;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceSynchronisation;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Der Abgleich zwischen Anlage und übernommenem Bestand.
 *
 * Die schwierigere Hälfte der Geräteverwaltung: Ein Gerät kann umbenannt, umgehängt,
 * getauscht oder entfernt worden sein — und keiner dieser Fälle darf eine Messreihe
 * zerstören.
 */
final class DeviceSynchronisationTest extends KernelTestCase
{
    use CreatesStructure;

    private const string ONE = 'fake-1';

    public function testWithoutChangesThereIsNothingToReport(): void
    {
        self::bootKernel();
        $connection = $this->adopted();

        self::assertTrue($this->synchronisation()->synchronise($connection)->isEmpty());
    }

    public function testANewDeviceIsOfferedAndNotCreated(): void
    {
        self::bootKernel();
        $connection = $this->adoptedOnlyFirst();

        $report = $this->synchronisation()->synchronise($connection);

        self::assertCount(3, $report->appeared);
        self::assertCount(1, $this->devices()->findFor($connection), 'Der Abgleich legt nichts an.');
    }

    public function testTheTargetRangeFollowsTheSystem(): void
    {
        self::bootKernel();
        $connection = $this->adopted();
        $device = $this->device($connection, self::ONE);
        $expected = $device->getTargetRange();
        $device->setTargetRange(null);

        $this->synchronisation()->synchronise($connection);

        self::assertNotNull($expected);
        self::assertEquals($expected, $device->getTargetRange());
    }

    public function testADeviceThatIsGoneIsReportedAndKept(): void
    {
        self::bootKernel();
        $connection = $this->adopted();
        $this->provider()->useLandscape([]);

        $report = $this->synchronisation()->synchronise($connection);

        self::assertCount(4, $report->missing);
        self::assertCount(4, $this->devices()->findFor($connection), 'Gelöscht wird nichts.');
        self::assertSame(DeviceState::Missing, $report->missing[0]->getState());
    }

    public function testARenameAtTheSystemIsProposedAndNotApplied(): void
    {
        self::bootKernel();
        $connection = $this->adopted();
        $this->renameAtProvider('Wohnzimmer neu');

        $report = $this->synchronisation()->synchronise($connection);

        self::assertCount(1, $report->renamed);
        self::assertSame('Wohnzimmer neu', $report->renamed[0]->providerName);
        self::assertSame('Wohnzimmer', $report->renamed[0]->device->getName(), 'Vorgeschlagen, nicht übernommen.');
    }

    public function testTheProposedNameCanBeAccepted(): void
    {
        self::bootKernel();
        $connection = $this->adopted();
        $this->renameAtProvider('Wohnzimmer neu');
        $this->synchronisation()->synchronise($connection);

        $device = $this->device($connection, self::ONE);
        $device->acceptProviderName();

        self::assertSame('Wohnzimmer neu', $device->getName());
    }

    public function testANameGivenHereSurvivesTheSynchronisation(): void
    {
        self::bootKernel();
        $connection = $this->adopted();
        $this->device($connection, self::ONE)->rename('Bad oben');
        $this->devices()->save($this->device($connection, self::ONE));

        $this->renameAtProvider('Wohnzimmer neu');
        $report = $this->synchronisation()->synchronise($connection);

        // Wer sein Gerät benannt hat, will es nach dem nächsten Abgleich nicht wieder
        // anders heißen sehen — und auch nicht danach gefragt werden.
        self::assertSame([], $report->renamed);
        self::assertSame('Bad oben', $this->device($connection, self::ONE)->getName());
    }

    public function testChangedCapabilitiesAreTakenOver(): void
    {
        self::bootKernel();
        $connection = $this->adopted();
        $this->replaceCapabilities([Capability::TemperatureRead, Capability::SwitchWrite]);

        $report = $this->synchronisation()->synchronise($connection);

        self::assertCount(1, $report->changed);
        self::assertContains(Capability::SwitchWrite, $report->changed[0]->added);
        self::assertContains(Capability::TemperatureWrite, $report->changed[0]->removed);

        $device = $this->device($connection, self::ONE);

        self::assertTrue($device->can(Capability::SwitchWrite));
        self::assertFalse($device->can(Capability::TemperatureWrite));
    }

    public function testTheContactIsNotedOnEveryReportedDevice(): void
    {
        self::bootKernel();
        $connection = $this->adopted();

        $this->synchronisation()->synchronise($connection);

        $device = $this->device($connection, self::ONE);

        self::assertSame(DeviceState::Present, $device->getState());
        self::assertNotNull($device->getLastContactAt());
    }

    private function renameAtProvider(string $name): void
    {
        $this->provider()->useLandscape([[
            'id' => self::ONE,
            'name' => $name,
            'model' => 'Attrappe Thermostat',
            'base' => 21.0,
            'capabilities' => [Capability::TemperatureRead, Capability::TemperatureWrite],
            'unknown' => [],
        ]]);
    }

    /**
     * @param list<Capability> $capabilities
     */
    private function replaceCapabilities(array $capabilities): void
    {
        $this->provider()->useLandscape([[
            'id' => self::ONE,
            'name' => 'Wohnzimmer',
            'model' => 'Attrappe Thermostat',
            'base' => 21.0,
            'capabilities' => $capabilities,
            'unknown' => [],
        ]]);
    }

    private function adopted(): SmartHomeConnection
    {
        $connection = $this->connection();
        $selection = [];

        foreach ($this->service(DeviceDiscovery::class)->offers($connection) as $offer) {
            $selection[$offer->candidate->externalId] = null;
        }

        $this->service(DeviceDiscovery::class)->adopt($connection, $selection);

        return $connection;
    }

    private function adoptedOnlyFirst(): SmartHomeConnection
    {
        $connection = $this->connection();
        $this->service(DeviceDiscovery::class)->adopt($connection, [self::ONE => null]);

        return $connection;
    }

    private function device(SmartHomeConnection $connection, string $externalId): SmartHomeDevice
    {
        return $this->devices()->findOneFor($connection, $externalId)
            ?? throw new \LogicException(\sprintf('Gerät "%s" fehlt.', $externalId));
    }

    private function connection(): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function synchronisation(): DeviceSynchronisation
    {
        return $this->service(DeviceSynchronisation::class);
    }

    private function devices(): SmartHomeDeviceRepository
    {
        return $this->service(SmartHomeDeviceRepository::class);
    }

    private function provider(): FakeSmartHomeProvider
    {
        return $this->service(FakeSmartHomeProvider::class);
    }
}
