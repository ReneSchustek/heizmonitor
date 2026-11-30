<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Enum\Capability;
use App\Enum\DeviceState;
use App\Enum\DeviceType;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Suche nach Geräten und ihre Übernahme.
 *
 * Die tragende Zusage steht im ersten Test: Gesucht heißt nicht übernommen. Eine Anlage
 * kennt oft Geräte, die niemanden interessieren — wer alles übernimmt, füllt die Messwerte
 * mit Zahlen, die keiner ansieht.
 */
final class DeviceDiscoveryTest extends KernelTestCase
{
    use CreatesStructure;

    public function testSearchingFindsDevicesAndCreatesNothing(): void
    {
        self::bootKernel();
        $connection = $this->connection();

        $offers = $this->discovery()->offers($connection);

        self::assertNotEmpty($offers);
        self::assertSame([], $this->devices()->findFor($connection));
    }

    public function testEveryOfferCarriesWhatIsNeededForTheDecision(): void
    {
        self::bootKernel();

        $offer = $this->discovery()->offers($this->connection())[0];

        self::assertNotSame('', $offer->candidate->name);
        self::assertNotSame('', $offer->candidate->model);
        self::assertFalse($offer->isAdopted());
        self::assertSame(DeviceType::Thermostat, $offer->type);
    }

    public function testOnlyTheSelectedDevicesAreAdopted(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $offers = $this->discovery()->offers($connection);

        $this->discovery()->adopt($connection, [$offers[0]->candidate->externalId => null]);

        $devices = $this->devices()->findFor($connection);

        self::assertCount(1, $devices);
        self::assertSame($offers[0]->candidate->name, $devices[0]->getName());
    }

    public function testTheRoomIsSetInTheSameStep(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $room = $this->room($connection);
        $offers = $this->discovery()->offers($connection);

        $this->discovery()->adopt($connection, [$offers[0]->candidate->externalId => $room]);

        self::assertSame($room, $this->devices()->findFor($connection)[0]->getRoom());
    }

    public function testAnAdoptedDeviceCarriesItsCapabilities(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $offers = $this->discovery()->offers($connection);

        $this->discovery()->adopt($connection, [$offers[0]->candidate->externalId => null]);

        $device = $this->devices()->findFor($connection)[0];

        self::assertSame($offers[0]->candidate->capabilities, $device->capabilities());
        self::assertTrue($device->can(Capability::TemperatureWrite));
        self::assertSame(DeviceState::Present, $device->getState());
    }

    public function testAdoptingTwiceCreatesNoDuplicate(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $selection = $this->everything($connection);

        $this->discovery()->adopt($connection, $selection);
        $again = $this->discovery()->adopt($connection, $selection);

        self::assertSame([], $again, 'Beim zweiten Mal gibt es nichts mehr zu übernehmen.');
        self::assertCount(\count($selection), $this->devices()->findFor($connection));
    }

    public function testAnAdoptedDeviceIsShownButNotOfferedAgain(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $offers = $this->discovery()->offers($connection);
        $this->discovery()->adopt($connection, [$offers[0]->candidate->externalId => null]);

        $again = $this->discovery()->offers($connection);

        // Wer sucht, will sehen, was da ist — nicht nur, was noch fehlt.
        self::assertCount(\count($offers), $again);
        self::assertTrue($again[0]->isAdopted());
    }

    public function testTwoConnectionsWithTheSameExternalIdKeepTwoDevices(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Zwei Anlagen');
        $first = $this->connection($property, 'Erste');
        $second = $this->connection($property, 'Zweite');

        $this->discovery()->adopt($first, $this->everything($first));
        $this->discovery()->adopt($second, $this->everything($second));

        // Zwei Anlagen vergeben ihre Kennungen unabhängig voneinander. Wer sie global
        // eindeutig annimmt, sperrt die zweite Anlage aus.
        self::assertCount(4, $this->devices()->findFor($first));
        self::assertCount(4, $this->devices()->findFor($second));
    }

    public function testADeviceWithoutKnownCapabilitiesIsOfferedAnyway(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->provider()->useLandscape([[
            'id' => 'leer-1',
            'name' => 'Unbekanntes Gerät',
            'model' => 'Modell X',
            'base' => 20.0,
            'capabilities' => [],
            'unknown' => ['rauchmelder'],
        ]]);

        $offers = $this->discovery()->offers($connection);

        self::assertCount(1, $offers);
        self::assertFalse($offers[0]->isUsable());
        self::assertSame(DeviceType::Other, $offers[0]->type);
    }

    /**
     * @return array<string, Room|null>
     */
    private function everything(SmartHomeConnection $connection): array
    {
        $selection = [];

        foreach ($this->discovery()->offers($connection) as $offer) {
            $selection[$offer->candidate->externalId] = null;
        }

        return $selection;
    }

    private function connection(?Property $property = null, string $name = 'Anlage'): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $property ?? $this->createProperty('Haus'),
            $name,
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function room(SmartHomeConnection $connection): Room
    {
        return $this->createRoom($this->createUnit($connection->getProperty(), 'Wohnung'), 'Bad');
    }

    private function discovery(): DeviceDiscovery
    {
        return $this->service(DeviceDiscovery::class);
    }

    private function devices(): SmartHomeDeviceRepository
    {
        return $this->service(SmartHomeDeviceRepository::class);
    }

    private function provider(): FakeSmartHomeProvider
    {
        return $this->service(FakeSmartHomeProvider::class);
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
