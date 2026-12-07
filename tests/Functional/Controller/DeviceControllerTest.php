<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\TemperatureSource;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Geräte in der Oberfläche.
 *
 * Zwei Zusagen tragen: Die Suche legt nichts an, und übernommen wird mit Raum in einem
 * Schritt.
 */
final class DeviceControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('technik-betrachter@example.org'));

        $client->request('GET', '/technik');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysWhatIsMissing(): void
    {
        $client = $this->administratorClient();

        $crawler = $client->request('GET', '/technik');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testTheSearchShowsCandidatesAndCreatesNothing(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();

        $crawler = $client->request('GET', '/verbindungen/'.$connection->getId().'/technik');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('Wohnzimmer', $crawler->filter('form')->text());
        self::assertSame([], $this->devices()->findFor($connection));
    }

    public function testOnlyTheTickedDevicesAreAdoptedWithTheirRoom(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $room = $this->createRoom($this->createUnit($connection->getProperty(), 'Wohnung'), 'Bad');

        $crawler = $client->request('GET', '/verbindungen/'.$connection->getId().'/technik');
        $client->submit($crawler->filter('form')->form(), [
            'device[fake-1][adopt]' => '1',
            'device[fake-1][room]' => (string) $room->getId(),
        ]);

        self::assertResponseRedirects('/technik');

        $devices = $this->devices()->findFor($connection);

        self::assertCount(1, $devices);
        self::assertSame('Wohnzimmer', $devices[0]->getName());
        self::assertSame($room->getId(), $devices[0]->getRoom()?->getId());
    }

    public function testAnAdoptionWithoutASelectionSaysSo(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();

        $crawler = $client->request('GET', '/verbindungen/'.$connection->getId().'/technik');
        $client->submit($crawler->filter('form')->form());

        self::assertResponseRedirects('/technik');
        self::assertSame([], $this->devices()->findFor($connection));
    }

    public function testAnAdoptedDeviceCannotBeTickedAgain(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);

        $crawler = $client->request('GET', '/verbindungen/'.$connection->getId().'/technik');

        self::assertCount(0, $crawler->filter('input[name="device[fake-1][adopt]"]'));
        self::assertStringContainsString('Bereits übernommen', $crawler->filter('form')->text());
    }

    public function testAListParameterInTheAddressIsIgnored(): void
    {
        $client = $this->administratorClient();
        $this->connection();

        $client->request('GET', '/technik?search[]=a&raum[]=1');

        self::assertResponseIsSuccessful();
    }

    public function testTheListFiltersByTypeAndSearch(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);

        // Die Liste ist die letzte Kachel der Seite; davor steht die mit den Filtern.
        $onlySwitches = $client->request('GET', '/technik?typ=switchable')->filter('.card')->last()->text();

        self::assertStringContainsString('Steckdose Flur', $onlySwitches);
        self::assertStringNotContainsString('Wohnzimmer', $onlySwitches);

        $searched = $client->request('GET', '/technik?search=Schlafzimmer')->filter('.card')->last()->text();

        self::assertStringContainsString('Schlafzimmer', $searched);
        self::assertStringNotContainsString('Wohnzimmer', $searched);
    }

    public function testANameGivenHereIsKept(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);
        $device = $this->devices()->findOneFor($connection, 'fake-1');
        \assert($device instanceof SmartHomeDevice);

        $crawler = $client->request('GET', '/technik/'.$device->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), ['smart_home_device[name]' => 'Bad oben']);

        self::assertResponseRedirects('/technik');

        $reloaded = $this->devices()->find($device->getId());

        self::assertInstanceOf(SmartHomeDevice::class, $reloaded);
        self::assertSame('Bad oben', $reloaded->getName());
        self::assertTrue($reloaded->isNameOverridden());
    }

    public function testTheNameOfTheInstallationCanBeTakenBackOver(): void
    {
        // Wer den eigenen Namen einmal vergeben hat, sieht die Umbenennung an der Anlage
        // nur noch als Hinweis. Die Schaltfläche daneben ist der Weg zurück.
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);
        $device = $this->devices()->findOneFor($connection, 'fake-1');
        \assert($device instanceof SmartHomeDevice);

        $crawler = $client->request('GET', '/technik/'.$device->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), ['smart_home_device[name]' => 'Bad oben']);

        $crawler = $client->request('GET', '/technik');
        $path = '/technik/'.$device->getId().'/name';
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertResponseRedirects('/technik');

        $reloaded = $this->devices()->find($device->getId());

        self::assertInstanceOf(SmartHomeDevice::class, $reloaded);
        self::assertSame($reloaded->getProviderName(), $reloaded->getName());
        self::assertFalse($reloaded->isNameOverridden());
    }

    public function testTheRankForTheRoomTemperatureCanBeChosenAndNamesItsDefault(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);
        $device = $this->devices()->findOneFor($connection, 'fake-1');
        \assert($device instanceof SmartHomeDevice);

        $crawler = $client->request('GET', '/technik/'.$device->getId().'/bearbeiten');

        // Die Vorgabe steht als Wort da, nicht als Schlüssel.
        self::assertSelectorTextContains('form', 'Ohne Auswahl gilt die Geräteart: Heizkörperregler.');

        $client->submit($crawler->filter('form')->form(), [
            'smart_home_device[chosenTemperatureSource]' => (string) TemperatureSource::RoomSensor->value,
        ]);

        self::assertResponseRedirects('/technik');

        $reloaded = $this->devices()->find($device->getId());

        self::assertInstanceOf(SmartHomeDevice::class, $reloaded);
        self::assertSame(TemperatureSource::RoomSensor, $reloaded->getChosenTemperatureSource());
    }

    public function testADeviceCanBeSwitchedOff(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);
        $device = $this->devices()->findOneFor($connection, 'fake-1');
        \assert($device instanceof SmartHomeDevice);

        $crawler = $client->request('GET', '/technik');
        $path = '/technik/'.$device->getId().'/zustand';
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertResponseRedirects('/technik');

        $reloaded = $this->devices()->find($device->getId());

        self::assertInstanceOf(SmartHomeDevice::class, $reloaded);
        self::assertFalse($reloaded->isActive());
    }

    public function testTheSynchronisationReportsWhatChanged(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);

        $crawler = $client->request('GET', '/verbindungen');
        $path = '/verbindungen/'.$connection->getId().'/abgleich';
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $report = $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('Nichts zu melden', $report->text());
    }

    public function testTheDetailShowsTheMasterDataAndNoValuesYet(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);
        $device = $this->devices()->findOneFor($connection, 'fake-1');
        \assert($device instanceof SmartHomeDevice);

        $crawler = $client->request('GET', '/technik/'.$device->getId());

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('Attrappe Thermostat', $crawler->text());
        // Der Seitenaufruf befragt die Anlage nicht — er wäre sonst so langsam wie sie.
        self::assertStringContainsString('Noch nicht abgerufen', $crawler->text());
    }

    public function testTheLiveValuesShowOnlyWhatTheDeviceReports(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);
        $device = $this->devices()->findOneFor($connection, 'fake-4');
        \assert($device instanceof SmartHomeDevice);

        $crawler = $client->request('GET', '/technik/'.$device->getId().'/werte');

        // Die Steckdose meldet keine Ventilstellung — dann steht dort auch keine Zeile
        // dafür, weder mit Null noch mit einem Strich.
        self::assertStringNotContainsString('Ventilstellung', $crawler->text());
        self::assertStringContainsString('Abgefragt', $crawler->text());
    }

    public function testTheLiveValuesSayWhenNothingCouldBeFetched(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $this->adopt($connection);
        $device = $this->devices()->findOneFor($connection, 'fake-1');
        \assert($device instanceof SmartHomeDevice);

        $device->setActive(false);
        $this->devices()->save($device);

        $crawler = $client->request('GET', '/technik/'.$device->getId().'/werte');

        self::assertStringContainsString('abgeschaltet', $crawler->text());
    }

    public function testARoomShowsBothTargetsWithoutAveragingThem(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $room = $this->createRoom($this->createUnit($connection->getProperty(), 'Wohnung'), 'Wohnzimmer');
        $this->adopt($connection);

        foreach (['fake-1', 'fake-2'] as $externalId) {
            $device = $this->devices()->findOneFor($connection, $externalId);
            \assert($device instanceof SmartHomeDevice);
            $device->setRoom($room);
            $this->devices()->save($device);
        }

        $crawler = $client->request('GET', '/technik/raum/'.$room->getId().'/werte');
        $text = $crawler->text();

        // Zwei Vorgaben, zwei Zeilen: 21,0 °C und 18,0 °C stehen einzeln da.
        self::assertStringContainsString('21,0', $text);
        self::assertStringContainsString('18,0', $text);
        self::assertStringContainsString('Sollwerte', $text);
    }

    public function testAnActionWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();

        $client->request('POST', '/verbindungen/'.$connection->getId().'/abgleich');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testADeviceOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $own = $this->connection();
        $this->adopt($own);
        $ownDevice = $this->devices()->findOneFor($own, 'fake-1');
        \assert($ownDevice instanceof SmartHomeDevice);

        $foreignConnection = $this->connection($this->createProperty('Zweites Haus'));
        $this->adopt($foreignConnection);
        $foreign = $this->devices()->findOneFor($foreignConnection, 'fake-1');
        \assert($foreign instanceof SmartHomeDevice);

        foreach (['', '/werte', '/bearbeiten'] as $section) {
            $client->request('GET', '/technik/'.$foreign->getId().$section);

            self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode(), '/technik/{id}'.$section);
        }

        // Mit der Marke der eigenen Liste: Das Abschalten eines fremden Geräts greift nicht.
        $crawler = $client->request('GET', '/technik');
        $token = (string) $crawler->filter('form[action="/technik/'.$ownDevice->getId().'/zustand"] input[name="_token"]')->attr('value');
        $client->request('POST', '/technik/'.$foreign->getId().'/zustand', ['_token' => $token]);

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
        self::assertTrue($this->devices()->find($foreign->getId())?->isActive());
    }

    private function adopt(SmartHomeConnection $connection): void
    {
        $discovery = $this->service(DeviceDiscovery::class);
        $selection = [];

        foreach ($discovery->offers($connection) as $offer) {
            $selection[$offer->candidate->externalId] = null;
        }

        $discovery->adopt($connection, $selection);
    }

    private function connection(?Property $property = null): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $property ?? $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function devices(): SmartHomeDeviceRepository
    {
        return $this->service(SmartHomeDeviceRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('technik-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
