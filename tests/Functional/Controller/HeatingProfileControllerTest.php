<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\HeatingProfile;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\UserRole;
use App\Enum\WindowBehaviour;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\ControlCommandRepository;
use App\Repository\HeatingProfileRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Heizprofile in der Oberfläche.
 *
 * Die mitgelieferten Profile sind Vorschläge. Sie entstehen erst, wenn jemand sie anlegt,
 * und lassen sich danach ändern und löschen wie jedes andere.
 */
final class HeatingProfileControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('profil-betrachter@example.org'));

        $client->request('GET', '/heizprofile');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testNothingIsCreatedUnasked(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/heizprofile');

        // Vier ungefragt angelegte Profile stünden bei jedem herum, der sie nie wollte.
        self::assertSame([], $this->profiles()->findFor($property));
        self::assertCount(1, $crawler->filter('.empty-state'));
        self::assertStringContainsString('Komfort', $crawler->text());
    }

    public function testASuggestionBecomesAnOrdinaryProfile(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $path = '/heizprofile/vorlage/eco';
        $crawler = $client->request('GET', '/heizprofile');
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        $profiles = $this->profiles()->findFor($property);

        self::assertCount(1, $profiles);
        self::assertSame(19.0, $profiles[0]->getCelsius());
        self::assertResponseRedirects('/heizprofile/'.$profiles[0]->getId().'/bearbeiten');
    }

    public function testAProfileCanBeCreatedFromTheEmptyForm(): void
    {
        // Die Vorschläge sind ein Angebot, kein Zwang. Wer einen eigenen Wert fahren will,
        // braucht kein Profil, das er erst anlegt, um es sofort zu überschreiben.
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/heizprofile/neu');
        self::assertResponseIsSuccessful();

        $client->submit($crawler->filter('form')->form(), [
            'heating_profile[name]' => 'Arbeitszimmer tagsüber',
            'heating_profile[celsius]' => '20.5',
        ]);

        self::assertResponseRedirects('/heizprofile');

        $profiles = $this->profiles()->findFor($property);

        self::assertCount(1, $profiles);
        self::assertSame('Arbeitszimmer tagsüber', $profiles[0]->getName());
        self::assertSame(20.5, $profiles[0]->getCelsius());
    }

    public function testACreatedSuggestionCanBeChangedAndRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $profile = $this->profile($property);

        $crawler = $client->request('GET', '/heizprofile/'.$profile->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), [
            'heating_profile[name]' => 'Eigener Wert',
            'heating_profile[celsius]' => '20.5',
        ]);

        self::assertResponseRedirects('/heizprofile');
        self::assertSame('Eigener Wert', $this->profiles()->findFor($property)[0]->getName());

        $path = '/heizprofile/'.$profile->getId().'/entfernen';
        $crawler = $client->request('GET', '/heizprofile');
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertSame([], $this->profiles()->findFor($property));
    }

    public function testAnUnknownSuggestionInventsNothing(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $path = '/heizprofile/vorlage/eco';
        $crawler = $client->request('GET', '/heizprofile');
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', '/heizprofile/vorlage/tropisch', ['_token' => (string) $token]);

        self::assertResponseRedirects('/heizprofile');
        self::assertSame([], $this->profiles()->findFor($property));
    }

    public function testApplyingShowsThePreviewFirst(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $profile = $this->profile($property);

        $crawler = $client->request('GET', '/heizprofile/'.$profile->getId().'/anwenden');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        // Ohne Auswahl noch keine Vorschau: Ausgeführt wird erst nach Bestätigung.
        self::assertCount(0, $crawler->filter('form[action$="/senden"]'));
    }

    public function testApplyingShowsThePreviewAndSendsWhatWasConfirmed(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');
        $device = $this->device($property, $room);
        $profile = $this->profile($property);

        // Erster Schritt: Auswahl abschicken, Vorschau bekommen.
        $crawler = $client->request('GET', '/heizprofile/'.$profile->getId().'/anwenden');
        $crawler = $client->submit($crawler->filter('form')->form(), ['zimmer' => [(string) $room->getId()]]);

        self::assertStringContainsString($device->getName(), $crawler->text());

        // Zweiter Schritt: die Vorschau bestätigen. Gesendet wird, was dort stand.
        $client->submit($crawler->filter('form[action$="/senden"]')->form());

        $commands = $this->service(ControlCommandRepository::class)->findAll();

        self::assertCount(1, $commands);
        self::assertSame(['celsius' => 21.0], $commands[0]->getParameters());
        self::assertStringContainsString('Heizprofil', $commands[0]->getGroup()->getReason());
    }

    public function testWithoutASelectionNothingIsSent(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $profile = $this->profile($property);

        $crawler = $client->request('GET', '/heizprofile/'.$profile->getId().'/anwenden');
        $client->submit($crawler->filter('form')->form());

        // Kein Gerät gewählt: Die Vorschau bleibt leer, und es entsteht kein Befehl.
        self::assertSame([], $this->service(ControlCommandRepository::class)->findAll());
    }

    public function testADeviceWithoutWindowSenseIsNamed(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');
        $device = $this->device($property, $room);
        $profile = $this->profile($property);

        // Ein Gerät, das kein offenes Fenster meldet.
        $device->removeCapability(Capability::WindowRead);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        $crawler = $client->request('GET', '/heizprofile/'.$profile->getId().'/anwenden');
        $crawler = $client->submit($crawler->filter('form')->form(), ['zimmer' => [(string) $room->getId()]]);

        // Eine Einstellung, die dort wirkungslos bleibt, wird genannt statt verschwiegen.
        self::assertStringContainsString('Fensterverhalten ohne Wirkung', $crawler->text());
    }

    public function testAProfileOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $profile = $this->profile($this->createProperty('Zweites Haus'));

        $client->request('GET', '/heizprofile/'.$profile->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAnActionWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $profile = $this->profile($property);

        $client->request('POST', '/heizprofile/'.$profile->getId().'/entfernen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertCount(1, $this->profiles()->findFor($property));
    }

    private function profile(Property $property): HeatingProfile
    {
        $profile = new HeatingProfile($property, 'Komfort', 21.0);
        $profile->setWindow(WindowBehaviour::Pause);
        $this->profiles()->save($profile);

        return $profile;
    }

    private function device(Property $property, Room $room): SmartHomeDevice
    {
        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $device->setRoom($room);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        return $device;
    }

    private function profiles(): HeatingProfileRepository
    {
        return $this->service(HeatingProfileRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('profil-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
