<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\ControlCommandGroup;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\ControlGroupState;
use App\Enum\ControlOperation;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\ControlCommandRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ControlExecutor;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\HeatingControlService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Der Verlauf der Steueraktionen in der Oberfläche.
 *
 * Die Historie ist nicht löschbar — es gibt keine Schaltfläche und keine Adresse dafür.
 * Und ein Teilfehler ist in der Liste erkennbar, ohne die Aktion zu öffnen.
 */
final class ControlHistoryControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('verlauf-betrachter@example.org'));

        $client->request('GET', '/steuerung/verlauf');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAnEmptyPeriodSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/steuerung/verlauf');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testTheListShowsEachActionWithItsOutcome(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->executedAction($device, 19.0);

        $text = $client->request('GET', '/steuerung/verlauf?zeitraum=heute')->text();

        self::assertStringContainsString('Solltemperatur setzen', $text);
        self::assertStringContainsString('Vollständig ausgeführt', $text);
    }

    public function testAPartialFailureIsVisibleWithoutOpeningTheAction(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $second = $this->service(DeviceDiscovery::class)->adopt($device->getConnection(), ['fake-2' => null])[0];
        $this->setTarget($device, 21.0);
        $this->setTarget($second, 21.0);

        $this->service(HeatingControlService::class)->setTargetTemperature($device, 19.0, 'Von Hand');
        $group = $this->service(ControlCommandGroupRepository::class)->findAll()[0];
        $this->service(HeatingControlService::class)->setTargetTemperature($second, 19.0, 'Von Hand');

        $commands = $this->service(ControlCommandRepository::class)->findAll();
        $this->service(ControlExecutor::class)->execute($commands[0]);
        $this->service(FakeSmartHomeProvider::class)->acceptWithoutApplying();
        $this->service(ControlExecutor::class)->execute($commands[1]);

        $crawler = $client->request('GET', '/steuerung/verlauf?zeitraum=heute');

        self::assertGreaterThan(0, $crawler->filter('.badge--warn')->count());
        self::assertStringContainsString('Gescheitert', $crawler->text());
        self::assertSame(ControlGroupState::Completed, $group->getState());
    }

    public function testTheDetailShowsBeforeAndAfterPerDevice(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);

        $text = $client->request('GET', '/steuerung/verlauf/'.$group->getId())->text();

        // „21,0 °C → 19,0 °C" — die Form, die die Frage beantwortet, warum sich das
        // Heizverhalten verändert hat.
        self::assertStringContainsString('21,0', $text);
        self::assertStringContainsString('19,0', $text);
        self::assertStringContainsString('Ausgeführt', $text);
    }

    public function testTheRollbackIsOfferedAndCreatesANewAction(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);

        $crawler = $client->request('GET', '/steuerung/verlauf/'.$group->getId());

        self::assertStringContainsString('Rücknahme', $crawler->text());

        $client->submit($crawler->filter('form[action="/steuerung/verlauf/'.$group->getId().'/wiederherstellen"]')->form());

        self::assertResponseRedirects();

        $groups = $this->service(ControlCommandGroupRepository::class)->findAll();

        // Eine neue Aktion; die ursprüngliche bleibt unverändert.
        self::assertCount(2, $groups);
        self::assertSame(ControlGroupState::Completed, $group->getState());
        self::assertTrue($groups[1]->isRollback());
    }

    public function testAnActionThatCannotBeRolledBackSaysWhy(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->service(HeatingControlService::class)->setTargetTemperature($device, 19.0, 'Von Hand');
        $group = $this->service(ControlCommandGroupRepository::class)->findAll()[0];

        $text = $client->request('GET', '/steuerung/verlauf/'.$group->getId())->text();

        self::assertStringContainsString('lässt sich nicht zurücknehmen', $text);
    }

    public function testARollbackWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);

        $client->request('POST', '/steuerung/verlauf/'.$group->getId().'/wiederherstellen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertCount(1, $this->service(ControlCommandGroupRepository::class)->findAll());
    }

    public function testAnActionOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $own = $this->executedAction($device, 19.0);

        $foreign = new ControlCommandGroup($this->createProperty('Zweites Haus'), ControlOperation::SetTarget, 'Fremd', $this->service(ClockInterface::class)->now());
        $this->service(ControlCommandGroupRepository::class)->save($foreign);

        $client->request('GET', '/steuerung/verlauf/'.$foreign->getId());
        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());

        // Die Rücknahme ist eine Steueraktion. Mit der Marke der eigenen Seite greift sie bei
        // einer fremden Aktion trotzdem nicht.
        $crawler = $client->request('GET', '/steuerung/verlauf/'.$own->getId());
        $token = (string) $crawler->filter('form[action$="/wiederherstellen"] input[name="_token"]')->attr('value');
        $client->request('POST', '/steuerung/verlauf/'.$foreign->getId().'/wiederherstellen', ['_token' => $token]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertCount(2, $this->service(ControlCommandGroupRepository::class)->findAll());
    }

    public function testTheHistoryOffersNoWayToDeleteAnything(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $group = $this->executedAction($device, 19.0);

        $list = $client->request('GET', '/steuerung/verlauf?zeitraum=heute');
        $detail = $client->request('GET', '/steuerung/verlauf/'.$group->getId());

        // Eine Historie, die sich bereinigen lässt, belegt nichts.
        self::assertStringNotContainsString('entfernen', $list->text());
        self::assertStringNotContainsString('Entfernen', $detail->text());
    }

    private function setTarget(SmartHomeDevice $device, float $celsius): void
    {
        $this->service(FakeSmartHomeProvider::class)->execute(
            new ControlAction($device->getExternalId(), Capability::TemperatureWrite, $celsius, 'Vorbereitung'),
        );
    }

    private function executedAction(SmartHomeDevice $device, float $celsius): ControlCommandGroup
    {
        $result = $this->service(HeatingControlService::class)->setTargetTemperature($device, $celsius, 'Von Hand');
        self::assertNotNull($result->group);

        foreach ($this->service(ControlCommandRepository::class)->findAll() as $command) {
            $this->service(ControlExecutor::class)->execute($command);
        }

        return $result->group;
    }

    private function device(): SmartHomeDevice
    {
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');

        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $room);

        return $device;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('verlauf-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
