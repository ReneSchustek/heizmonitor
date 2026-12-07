<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Enum\Capability;
use App\Enum\ControlGroupState;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\ControlCommandRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ControlExecutor;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Steuerung mehrerer Räume in der Oberfläche.
 *
 * Die Vorschau ist Pflicht, und ohne Bestätigung geschieht nichts. Das sind die beiden
 * Zusagen, die hier geprüft werden — eine Aktion, die eine ganze Wohnung verstellt, soll
 * niemand aus Versehen auslösen.
 */
final class ControlControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('steuerung-betrachter@example.org'));

        $client->request('GET', '/steuerung');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutASelectionNothingIsPlanned(): void
    {
        $client = $this->administratorClient();
        $this->propertyWithRooms();

        $crawler = $client->request('GET', '/steuerung');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
        self::assertSame([], $this->service(ControlCommandRepository::class)->findAll());
    }

    public function testThePreviewShowsEachRoomWithItsOwnNewValue(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRooms();
        $this->setTargets(['fake-1' => 21.0, 'fake-2' => 19.0]);

        $crawler = $client->request('POST', '/steuerung', [
            'zimmer' => $this->roomIds($property),
            'aktion' => 'relative',
            'betrag' => '1',
        ]);

        $table = $crawler->filter('table')->text();

        // 21 wird 22, 19 wird 20 — nicht beide auf denselben Wert.
        self::assertStringContainsString('22,0', $table);
        self::assertStringContainsString('20,0', $table);
        // Und noch ist nichts geschehen.
        self::assertSame([], $this->service(ControlCommandRepository::class)->findAll());
    }

    public function testAnExcludedDeviceIsNamedWithItsReason(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRooms();
        $socket = $this->service(DeviceDiscovery::class)->adopt($this->connectionOf($property), ['fake-4' => null])[0];

        $crawler = $client->request('POST', '/steuerung', [
            'technik' => [(string) $socket->getId()],
            'aktion' => 'relative',
            'betrag' => '1',
        ]);

        $text = $crawler->text();

        self::assertStringContainsString('Nicht ausgeführt', $text);
        self::assertStringContainsString('unterstützt diese Aktion nicht', $text);
        // Ohne ausführbares Gerät bleibt die Schaltfläche aus und sagt warum.
        self::assertCount(1, $crawler->filter('button[disabled]'));
        self::assertStringContainsString('Nichts auszuführen', $text);
    }

    public function testOnlyAConfirmedPreviewCreatesCommands(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRooms();
        $this->setTargets(['fake-1' => 21.0, 'fake-2' => 19.0]);

        $crawler = $client->request('POST', '/steuerung', [
            'zimmer' => $this->roomIds($property),
            'aktion' => 'relative',
            'betrag' => '1',
        ]);

        $client->submit($crawler->filter('form[action="/steuerung/senden"]')->form());

        self::assertResponseRedirects();

        $commands = $this->service(ControlCommandRepository::class)->findAll();

        // Eine Aktion, zwei Befehle — und die bestätigten Werte, nicht neu gerechnete.
        self::assertCount(2, $commands);
        self::assertCount(1, $this->service(ControlCommandGroupRepository::class)->findAll());
        self::assertSame(
            [20.0, 22.0],
            $this->sorted(array_map(static fn ($command): float => (float) $command->getParameters()['celsius'], $commands)),
        );
    }

    public function testTheResultNamesSuccessesAndFailuresSeparately(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRooms();
        $this->setTargets(['fake-1' => 21.0, 'fake-2' => 19.0]);

        $crawler = $client->request('POST', '/steuerung', [
            'zimmer' => $this->roomIds($property),
            'aktion' => 'relative',
            'betrag' => '1',
        ]);
        $client->submit($crawler->filter('form[action="/steuerung/senden"]')->form());

        $commands = $this->service(ControlCommandRepository::class)->findAll();
        $this->service(ControlExecutor::class)->execute($commands[0]);
        $this->service(FakeSmartHomeProvider::class)->acceptWithoutApplying();
        $this->service(ControlExecutor::class)->execute($commands[1]);

        $group = $commands[0]->getGroup();
        $text = $client->request('GET', '/steuerung/ergebnis/'.$group->getId())->text();

        // Keine Sammelmeldung „erfolgreich", solange ein Befehl gescheitert ist.
        self::assertSame(ControlGroupState::PartiallyFailed, $group->getState());
        self::assertStringContainsString('Teilweise gescheitert', $text);
        self::assertStringContainsString('1 erfolgreich, 1 fehlgeschlagen', $text);
    }

    public function testTheOperatingModeIsPreviewedAndThenSent(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRooms();

        $crawler = $client->request('POST', '/steuerung', [
            'zimmer' => $this->roomIds($property),
            'aktion' => 'mode',
            'modus' => 'manual',
        ]);

        self::assertStringContainsString('Handbetrieb', $crawler->filter('table')->text());
        self::assertSame([], $this->service(ControlCommandRepository::class)->findAll());

        $client->submit($crawler->filter('form[action="/steuerung/senden"]')->form());

        $commands = $this->service(ControlCommandRepository::class)->findAll();

        // Die in der Vorschau bestätigte Betriebsart, nicht die Vorgabe.
        self::assertSame(
            ['manual', 'manual'],
            array_map(static fn ($command): string => (string) $command->getParameters()['mode'], $commands),
        );
    }

    public function testAnActionWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRooms();

        $client->request('POST', '/steuerung/senden', [
            'zimmer' => $this->roomIds($property),
            'aktion' => 'relative',
            'betrag' => '1',
        ]);

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->service(ControlCommandRepository::class)->findAll());
    }

    /**
     * @param list<float> $values
     *
     * @return list<float>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    /**
     * @return list<string>
     */
    private function roomIds(Property $property): array
    {
        return array_map(
            static fn (Room $room): string => (string) $room->getId(),
            $this->service(RoomRepository::class)->findActiveFor($property),
        );
    }

    /**
     * @param array<string, float> $targets
     */
    private function setTargets(array $targets): void
    {
        $provider = $this->service(FakeSmartHomeProvider::class);

        foreach ($targets as $externalId => $celsius) {
            $provider->execute(new ControlAction($externalId, Capability::TemperatureWrite, $celsius, 'Vorbereitung'));
        }
    }

    private function connectionOf(Property $property): SmartHomeConnection
    {
        return $this->service(SmartHomeConnectionRepository::class)->findFor($property)[0];
    }

    private function propertyWithRooms(): Property
    {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');

        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        foreach (['fake-1' => 'Wohnzimmer', 'fake-2' => 'Schlafzimmer'] as $externalId => $name) {
            $room = $this->createRoom($unit, $name);
            $device = $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
            $this->service(DeviceRooms::class)->place($device, $room);
        }

        self::assertCount(2, $this->service(SmartHomeDeviceRepository::class)->findForProperty($property));

        return $property;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('steuerung-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
