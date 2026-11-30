<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Automation;
use App\Entity\AutomationAction;
use App\Entity\AutomationCondition;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\AutomationActionKind;
use App\Enum\AutomationConditionKind;
use App\Enum\AutomationTriggerKind;
use App\Enum\Capability;
use App\Enum\UserRole;
use App\Repository\AutomationRepository;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\TemperatureRange;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Oberfläche der Automationen.
 *
 * Der Probelauf führt nachweislich nichts aus. Er ist die wichtigste der vier
 * Sicherungen, und der Test sieht hinterher nach, dass nichts geschah.
 *
 * Eine Automation, die nie auslösen kann, entsteht gar nicht erst. Ein Fensterauslöser
 * ohne Fensterkontakt wird abgelehnt, statt stumm zu bleiben.
 */
final class AutomationControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Property $property;

    private Room $room;

    private SmartHomeDevice $device;

    public function testTheOverviewListsWhatIsSetUp(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->automation();

        $crawler = $client->request('GET', '/automationen');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Nachtabsenkung', $crawler->text());
    }

    public function testAnAutomationCanBeCreatedChangedAndRemoved(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/automationen/neu');
        self::assertResponseIsSuccessful();

        // Unmittelbar geschickt statt über das Formular: Eine Sammlung mit `allow_add`
        // rendert ohne JavaScript keine Zeile, und der Browser der Prüfstrecke hat keins.
        $client->request('POST', '/automationen/neu', ['automation' => $this->submission($crawler)]);

        self::assertResponseRedirects('/automationen');
        $automations = $this->automations()->findForProperty($this->property);
        self::assertCount(1, $automations);
        self::assertCount(1, $automations[0]->getActions());

        $crawler = $client->request('GET', '/automationen/'.$automations[0]->getId().'/bearbeiten');
        $client->request('POST', '/automationen/'.$automations[0]->getId().'/bearbeiten', [
            'automation' => ['name' => 'Anders'] + $this->submission($crawler),
        ]);

        self::assertSame('Anders', $this->automations()->findForProperty($this->property)[0]->getName());

        $client->request('POST', '/automationen/'.$automations[0]->getId().'/entfernen', [
            '_token' => $this->tokenFor($client, '/automationen', '/entfernen'),
        ]);

        self::assertSame([], $this->automations()->findForProperty($this->property));
    }

    public function testAnAutomationWithoutAnActionIsRefused(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/automationen/neu');
        $values = $this->submission($crawler);
        unset($values['actions']);
        $client->request('POST', '/automationen/neu', ['automation' => $values]);

        // Eine Regel, die nichts tut, ist keine Regel, sondern eine Notiz.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->automations()->findForProperty($this->property));
    }

    public function testAWindowTriggerWithoutAContactIsRefused(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/automationen/neu');
        $values = $this->submission($crawler);
        $values['trigger'] = AutomationTriggerKind::WindowOpen->value;
        $values['triggerDevice'] = (string) $this->device->getId();
        unset($values['triggerRoom'], $values['triggerValue']);
        $client->request('POST', '/automationen/neu', ['automation' => $values]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('form', 'meldet keine Fensterstellung');
        self::assertSame([], $this->automations()->findForProperty($this->property));
    }

    public function testTheDryRunShowsTheOutcomeAndExecutesNothing(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $automation = $this->automation();

        $crawler = $client->request('GET', '/automationen/'.$automation->getId().'/probelauf');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.notice', 'nichts ausgeführt');
        self::assertStringContainsString('Blick zurück', $crawler->text());
        self::assertSame(0, $this->service(ControlCommandGroupRepository::class)->count([]));
    }

    public function testTheLogIsReachableAndEmptyAtFirst(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $automation = $this->automation();

        $client->request('GET', '/automationen/'.$automation->getId().'/protokoll');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty-state', 'Noch kein Lauf');
    }

    public function testAnAutomationCanBeSwitchedOffAndOnAgain(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $automation = $this->automation();

        $client->request('POST', '/automationen/'.$automation->getId().'/schalter', [
            '_token' => $this->tokenFor($client, '/automationen', '/schalter'),
        ]);

        self::assertFalse($this->automations()->findForProperty($this->property)[0]->isActive());

        $client->request('POST', '/automationen/'.$automation->getId().'/schalter', [
            '_token' => $this->tokenFor($client, '/automationen', '/schalter'),
        ]);

        self::assertTrue($this->automations()->findForProperty($this->property)[0]->isActive());
    }

    public function testAnAutomationOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->automation();

        $other = new Automation($this->createProperty('Zweites Haus'), 'Fremd', AutomationTriggerKind::TemperatureBelow);
        $other->setTriggerValue(18.0);
        $action = new AutomationAction(AutomationActionKind::SetTarget);
        $action->setValue(22.0);
        $other->addAction($action);
        $this->automations()->save($other);

        $client->request('GET', '/automationen/'.$other->getId().'/bearbeiten');
        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());

        // Auch mit gültiger Marke: Die Schaltung einer fremden Automation greift nicht durch.
        $client->request('POST', '/automationen/'.$other->getId().'/schalter', [
            '_token' => $this->tokenFor($client, '/automationen', '/schalter'),
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertTrue($this->automations()->find($other->getId())?->isActive());
    }

    public function testWithoutAPropertyThePagesExplainThemselves(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/automationen');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/automationen/neu');
        self::assertResponseRedirects('/automationen');
    }

    public function testAViewerReachesNoneOfThesePages(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('automation-betrachter@example.org'));
        $this->prepare();

        $client->request('GET', '/automationen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAConditionWithWeekdaysSurvivesTheRoundTrip(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/automationen/neu');
        $values = $this->submission($crawler);
        $values['weekdays'] = ['1', '3'];
        $values['conditions'] = [
            ['kind' => AutomationConditionKind::Weekday->value, 'weekdays' => ['6', '7']],
        ];
        $client->request('POST', '/automationen/neu', ['automation' => $values]);

        self::assertResponseRedirects('/automationen');

        $automation = $this->automations()->findForProperty($this->property)[0];
        self::assertSame([1, 3], $automation->getWeekdays());
        self::assertCount(1, $automation->getConditions());
        $condition = $automation->getConditions()->first();
        self::assertInstanceOf(AutomationCondition::class, $condition);
        self::assertSame([6, 7], $condition->getWeekdays());

        // Und beim Wiederanzeigen stehen sie angehakt da.
        $crawler = $client->request('GET', '/automationen/'.$automation->getId().'/bearbeiten');
        self::assertSame(2, $crawler->filter('input[name="automation[weekdays][]"][checked]')->count());
    }

    public function testAnAutomationWithoutANameIsNotSaved(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/automationen/neu');
        $values = $this->submission($crawler);
        $values['name'] = '';
        $client->request('POST', '/automationen/neu', ['automation' => $values]);

        // Eine halbe Automation entsteht nicht: Das Formular trägt den Fehler am Feld.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->automations()->findForProperty($this->property));
    }

    public function testAConditionWithoutAKindIsRefusedAtTheField(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/automationen/neu');
        $values = $this->submission($crawler);
        $values['conditions'] = [['kind' => '', 'value' => '5']];
        $client->request('POST', '/automationen/neu', ['automation' => $values]);

        // Gemeldet und nicht stillschweigend verworfen: Wer eine Zeile angelegt hat, wollte
        // etwas damit.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->automations()->findForProperty($this->property));
    }

    /**
     * Die Felder einer vollständigen Automation, samt der Marke aus dem Formular.
     *
     * @return array<string, mixed>
     */
    private function submission(Crawler $crawler): array
    {
        return [
            'name' => 'Nachtabsenkung',
            'trigger' => AutomationTriggerKind::TemperatureBelow->value,
            'triggerRoom' => (string) $this->room->getId(),
            'triggerValue' => '18',
            'dailyLimit' => '6',
            'actions' => [
                ['kind' => AutomationActionKind::SetTarget->value, 'room' => (string) $this->room->getId(), 'value' => '22'],
            ],
            '_token' => (string) $crawler->filter('input[name="automation[_token]"]')->first()->attr('value'),
        ];
    }

    private function prepare(): void
    {
        $this->property = $this->createProperty('Haus');
        $unit = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($unit, 'Bad');

        $connection = new SmartHomeConnection($this->property, 'Anlage', 'fake', 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $this->device = new SmartHomeDevice($connection, 'ext-1', 'Thermostat Bad');
        $this->device->setRoom($this->room);
        $this->device->addCapability(Capability::TemperatureWrite);
        $this->device->setTargetRange(new TemperatureRange(8.0, 28.0, 0.5));
        $this->device->reportedAt($this->service(ClockInterface::class)->now());
        $this->service(SmartHomeDeviceRepository::class)->save($this->device);
    }

    private function automation(): Automation
    {
        $automation = new Automation($this->property, 'Nachtabsenkung', AutomationTriggerKind::TemperatureBelow);
        $automation->setTriggerRoom($this->room);
        $automation->setTriggerValue(18.0);

        $action = new AutomationAction(AutomationActionKind::SetTarget);
        $action->setRoom($this->room);
        $action->setValue(22.0);
        $automation->addAction($action);
        $this->automations()->save($automation);

        return $automation;
    }

    private function tokenFor(KernelBrowser $client, string $page, string $suffix): string
    {
        $crawler = $client->request('GET', $page);

        return (string) $crawler->filter('form[action$="'.$suffix.'"] input[name="_token"]')->first()->attr('value');
    }

    private function automations(): AutomationRepository
    {
        return $this->service(AutomationRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('automation-verwalter@example.org', UserRole::Admin));

        return $client;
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
