<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\HeatingProfile;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Message\PollConnection;
use App\Repository\ControlCommandRepository;
use App\Repository\HeatingProfileRepository;
use App\Repository\PropertyRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ConnectionPoller;
use App\Service\ControlExecutor;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Die Schnellaktionen der Startseite.
 *
 * Der Weg wird kürzer, nicht unsicherer. Geprüft wird deshalb vor allem, dass ein Klick
 * allein nichts ausführt: Die Vorschau kommt zuerst, und erst ihre Bestätigung sendet.
 *
 * Ohne Auswahl sind alle Zimmer gemeint — und die Vorschau sagt das, bevor sie etwas
 * tut.
 */
final class QuickActionControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerSeesNoBarAndNoCheckbox(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('schnell-betrachter@example.org'));
        $this->installation();

        $crawler = $client->request('GET', '/');

        self::assertCount(0, $crawler->filter('.quick-bar'));
        self::assertCount(0, $crawler->filter('[data-quick-action-target="room"]'));
    }

    public function testAViewerIsRefusedAtTheEndpoints(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('schnell-betrachter@example.org'));
        $this->installation();

        $client->request('POST', '/schnellaktion/vorschau');
        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());

        $client->request('POST', '/schnellaktion/senden');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testTheBarNamesHowManyRoomsAreMeant(): void
    {
        $client = $this->administratorClient();
        $this->installation();

        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('.quick-bar'));
        // Niemand soll eine Auswahl vermuten, die es nicht gibt.
        self::assertStringContainsString('alle 2 Räume', $crawler->filter('.quick-bar')->text());
    }

    public function testTheBarOffersOnlyProfilesThatExist(): void
    {
        $client = $this->administratorClient();
        $property = $this->installation();

        $crawler = $client->request('GET', '/');
        self::assertStringNotContainsString('Eco', $crawler->filter('.quick-bar')->text());

        $this->profile($property, 'Eco', 19.0);
        $crawler = $client->request('GET', '/');

        // Ein Knopf ohne Profil dahinter verspräche etwas, das die Anwendung nicht hält.
        self::assertStringContainsString('Eco', $crawler->filter('.quick-bar')->text());
    }

    public function testAStepShowsThePreviewAndSendsNothing(): void
    {
        $client = $this->administratorClient();
        $this->installation();

        $crawler = $this->preview($client, ['schritt' => '1']);

        self::assertStringContainsString('Vorschau', $crawler->text());
        self::assertStringContainsString('22,0', $crawler->text());
        // Ein Klick allein führt nichts aus.
        self::assertSame([], $this->service(ControlCommandRepository::class)->findAll());
    }

    public function testWithoutASelectionAllRoomsAreMeant(): void
    {
        $client = $this->administratorClient();
        $this->installation();

        $crawler = $this->preview($client, ['schritt' => '1']);

        self::assertStringContainsString('alle 2 Räume', $crawler->text());
        // Zwei Zimmer, zwei Geräte.
        self::assertCount(2, $crawler->filter('tbody tr'));
    }

    public function testASelectionLimitsTheAction(): void
    {
        $client = $this->administratorClient();
        $property = $this->installation();
        $room = $this->service(RoomRepository::class)->findActiveFor($property)[0];

        $crawler = $this->preview($client, ['schritt' => '1', 'zimmer' => [(string) $room->getId()]]);

        self::assertStringContainsString('einen gewählten Raum', $crawler->text());
        self::assertCount(1, $crawler->filter('tbody tr'));
    }

    public function testTheConfirmedPreviewIsWhatGetsSent(): void
    {
        $client = $this->administratorClient();
        $this->installation();

        $crawler = $this->preview($client, ['schritt' => '-1']);
        $client->submit($crawler->filter('form')->form());

        $commands = $this->service(ControlCommandRepository::class)->findAll();

        self::assertCount(2, $commands);
        // Gesendet wird der bestätigte Zielwert, nicht der Betrag: Die Vorschau ist
        // verbindlich.
        self::assertSame(['celsius' => 20.0], $commands[0]->getParameters());
        self::assertStringContainsString('Schnellaktion', $commands[0]->getGroup()->getReason());
    }

    public function testAProfileIsAppliedAsAnAbsoluteValue(): void
    {
        $client = $this->administratorClient();
        $property = $this->installation();
        $profile = $this->profile($property, 'Eco', 19.0);

        $crawler = $this->preview($client, ['profil' => (string) $profile->getId()]);
        $client->submit($crawler->filter('form')->form());

        $commands = $this->service(ControlCommandRepository::class)->findAll();

        self::assertCount(2, $commands);
        self::assertSame(['celsius' => 19.0], $commands[0]->getParameters());
        self::assertStringContainsString('Eco', $commands[0]->getGroup()->getReason());
    }

    public function testAProfileOfAnotherPropertyIsIgnored(): void
    {
        $client = $this->administratorClient();
        $this->installation();
        $foreign = $this->profile($this->createProperty('Zweites Haus'), 'Fremd', 15.0);

        $crawler = $this->preview($client, ['profil' => (string) $foreign->getId()]);

        // Weder Schritt noch gültiges Profil: Es gibt nichts vorzuschlagen.
        self::assertStringNotContainsString('tbody', $crawler->html());
    }

    public function testAnExcludedDeviceIsNamedWithItsReason(): void
    {
        $client = $this->administratorClient();
        $property = $this->installation();
        $device = $this->service(SmartHomeDeviceRepository::class)->findForProperty($property)[0];

        $device->setActive(false);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        $crawler = $this->preview($client, ['schritt' => '1']);

        // Ein Ergebnis, das den ausgeschlossenen verschweigt, sieht vollständig aus.
        self::assertStringContainsString($device->getName(), $crawler->filter('.list')->text());
    }

    public function testSendingWithoutAnythingToDoSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->installation();

        $crawler = $client->request('GET', '/');
        $token = (string) $crawler->filter('[data-quick-action-token-value]')->attr('data-quick-action-token-value');

        $client->request('POST', '/schnellaktion/senden', ['_token' => $token]);

        self::assertStringContainsString('Nichts ausgeführt', $client->getResponse()->getContent() ?: '');
        self::assertSame([], $this->service(ControlCommandRepository::class)->findAll());
    }

    public function testAnActionWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $this->installation();

        $client->request('POST', '/schnellaktion/vorschau', ['schritt' => '1']);

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheVacationFormTakesTheSelectionAlong(): void
    {
        $client = $this->administratorClient();
        $property = $this->installation();
        $room = $this->service(RoomRepository::class)->findActiveFor($property)[0];

        $crawler = $client->request('GET', '/auszeit/urlaub?zimmer%5B%5D='.$room->getId());

        // Wer aus der Leiste kommt, hat seine Zimmer schon gewählt.
        $checked = $crawler->filter('input[name="vacation[rooms][]"][checked]');

        self::assertCount(1, $checked);
        self::assertSame((string) $room->getId(), $checked->attr('value'));
    }

    public function testAnObjectThatDisappearsWhileThePageIsOpenEndsTheAction(): void
    {
        $client = $this->administratorClient();
        $property = $this->installation();
        $token = $this->tokenOf($client);

        // Das Objekt wird abgeschaltet, während die Startseite offen steht.
        $property->setActive(false);
        $this->service(PropertyRepository::class)->save($property);

        $client->request('POST', '/schnellaktion/vorschau', ['_token' => $token, 'schritt' => '1']);
        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());

        $client->request('POST', '/schnellaktion/senden', ['_token' => $token, 'schritt' => '1']);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testAfterTheRunAFreshReadingIsRequested(): void
    {
        $client = $this->administratorClient();
        $this->installation();

        $crawler = $this->preview($client, ['schritt' => '-1']);
        $client->submit($crawler->filter('form')->form());
        $this->executePending();

        // Die Kacheln zeigen Gemessenes, nicht Gesetztes. Den neuen Sollwert dort
        // einzusetzen, ohne ihn gemessen zu haben, wäre eine erfundene Zahl — also wird
        // gemessen. Abgefragt wird über den gewöhnlichen Lauf, je Verbindung einmal.
        $polls = array_filter(
            $this->dispatched(),
            static fn (object $message): bool => $message instanceof PollConnection,
        );

        self::assertCount(1, $polls);
    }

    public function testTheFreshReadingReachesTheTiles(): void
    {
        $client = $this->administratorClient();
        $property = $this->installation();

        $crawler = $this->preview($client, ['schritt' => '-1']);
        $client->submit($crawler->filter('form')->form());
        $this->executePending();

        // Der Lauf, um den gebeten wurde — im Betrieb erledigt ihn ein Arbeiter.
        foreach ($this->service(SmartHomeConnectionRepository::class)->findFor($property) as $connection) {
            $this->service(ConnectionPoller::class)->poll($connection);
        }

        // Nur die Kacheln werden nachgeladen, nicht die Seite.
        self::assertStringContainsString('20,0', $client->request('GET', '/kacheln')->text());
    }

    /**
     * @return list<object>
     */
    private function dispatched(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_values(array_map(
            static fn (Envelope $envelope): object => $envelope->getMessage(),
            $transport->getSent(),
        ));
    }

    public function testAPartialFailureIsShownAsSuch(): void
    {
        $client = $this->administratorClient();
        $property = $this->installation();

        $crawler = $this->preview($client, ['schritt' => '-1']);
        $client->submit($crawler->filter('form')->form());

        // Ein Gerät verschwindet zwischen Auftrag und Ausführung: Sein Befehl wird
        // zurückgezogen, der andere läuft durch.
        $devices = $this->service(SmartHomeDeviceRepository::class)->findForProperty($property);
        $devices[0]->setActive(false);
        $this->service(SmartHomeDeviceRepository::class)->save($devices[0]);
        $this->executePending();

        $group = $this->service(ControlCommandRepository::class)->findAll()[0]->getGroup();
        $state = $client->request('GET', '/steuerung/ergebnis/'.$group->getId().'/stand')->text();

        // Keine Sammelmeldung „erfolgreich": Die Zahlen stehen einzeln da.
        self::assertStringContainsString('1', $state);
        self::assertStringContainsString($devices[0]->getName(), $state);
    }

    public function testAFinishedActionOffersTheWayBack(): void
    {
        $client = $this->administratorClient();
        $this->installation();

        $crawler = $this->preview($client, ['schritt' => '-1']);
        $client->submit($crawler->filter('form')->form());
        $this->executePending();

        $group = $this->service(ControlCommandRepository::class)->findAll()[0]->getGroup();
        $state = $client->request('GET', '/steuerung/ergebnis/'.$group->getId().'/stand');

        // Derselbe Rückweg wie im Verlauf — keine zweite Umsetzung.
        self::assertCount(1, $state->filter('a[href="/steuerung/verlauf/'.$group->getId().'"]'));
    }

    /**
     * Führt aus, was in der Warteschlange steht — im Betrieb tut das ein Arbeiter.
     */
    private function executePending(): void
    {
        foreach ($this->service(ControlCommandRepository::class)->findAll() as $command) {
            if (!$command->getState()->isFinished()) {
                $this->service(ControlExecutor::class)->execute($command);
            }
        }
    }

    private function tokenOf(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/');
        $token = $crawler->filter('[data-quick-action-token-value]');

        return $token->count() > 0 ? (string) $token->attr('data-quick-action-token-value') : '';
    }

    /**
     * Die Vorschau holen — so, wie es die Leiste tut.
     *
     * @param array<string, string|list<string>> $input
     */
    private function preview(KernelBrowser $client, array $input): Crawler
    {
        $crawler = $client->request('GET', '/');
        $token = (string) $crawler->filter('[data-quick-action-token-value]')->attr('data-quick-action-token-value');

        return $client->request('POST', '/schnellaktion/vorschau', ['_token' => $token, ...$input]);
    }

    /**
     * Zwei Zimmer mit je einem Thermostat auf 21 Grad.
     */
    private function installation(): Property
    {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');

        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        foreach (['fake-1' => 'Wohnzimmer', 'fake-2' => 'Schlafzimmer'] as $externalId => $name) {
            $room = $this->createRoom($unit, $name);
            self::assertInstanceOf(Room::class, $room);

            $device = $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
            $device->setRoom($room);
            $this->service(SmartHomeDeviceRepository::class)->save($device);
        }

        return $property;
    }

    private function profile(Property $property, string $name, float $celsius): HeatingProfile
    {
        $profile = new HeatingProfile($property, $name, $celsius);
        $this->service(HeatingProfileRepository::class)->save($profile);

        return $profile;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('schnell-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
