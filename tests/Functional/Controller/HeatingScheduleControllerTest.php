<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\DeviceGroup;
use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\ScheduleEntry;
use App\Enum\DayPattern;
use App\Enum\UserRole;
use App\Repository\DeviceGroupRepository;
use App\Repository\HeatingScheduleRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Zeitpläne in der Oberfläche.
 *
 * Geprüft wird vor allem, dass die Regel „der speziellste gewinnt" dort steht, dass
 * Anhalten kein Löschen ist und dass ein Plan eines fremden Objekts nicht erreichbar ist.
 */
final class HeatingScheduleControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('plan-betrachter@example.org'));

        $client->request('GET', '/zeitplan');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAnEmptyInstallationSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/zeitplan');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testTheRuleOfTheMostSpecificScheduleStandsInTheInterface(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $text = $client->request('GET', '/zeitplan')->text();

        self::assertStringContainsString('speziellste', $text);
        // Und dass die Pläne neben dem Wochenprogramm der Anlage stehen, nicht darüber.
        self::assertStringContainsString('neben dem Wochenprogramm', $text);
    }

    public function testAScheduleCanBeCreated(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/zeitplan/neu');
        $client->submit($crawler->filter('form')->form(), [
            'heating_schedule[name]' => 'Werktags',
            'heating_schedule[active]' => true,
        ]);

        $schedules = $this->schedules()->findFor($property);

        self::assertCount(1, $schedules);
        self::assertSame('Werktags', $schedules[0]->getName());
        self::assertResponseRedirects('/zeitplan/'.$schedules[0]->getId());
    }

    public function testAPointIsAddedWithoutSavingAnything(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/zeitplan/neu');
        $crawler = $client->submit($crawler->filter('button[name="punkt_mehr"]')->form([
            'heating_schedule[name]' => 'Werktags',
        ]));

        // Eine Zeile mehr ist noch keine Entscheidung: Das Formular kommt zurück, und
        // gespeichert ist nichts.
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.collection-item'));
        self::assertSame([], $this->schedules()->findFor($property));
    }

    public function testTwoScopesAtOnceAreRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');

        $group = new DeviceGroup($property, 'Erdgeschoss');
        $this->service(DeviceGroupRepository::class)->save($group);

        $crawler = $client->request('GET', '/zeitplan/neu');
        $crawler = $client->submit($crawler->filter('form')->form(), [
            'heating_schedule[name]' => 'Zweideutig',
            'heating_schedule[room]' => (string) $room->getId(),
            'heating_schedule[group]' => (string) $group->getId(),
        ]);

        // Ein Plan mit zwei Geltungsbereichen hätte keinen eindeutigen Rang mehr.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->schedules()->findFor($property));
        self::assertStringContainsString('nicht für mehreres', $crawler->text());
    }

    public function testTheWeekViewShowsAPatternInEveryColumn(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $schedule = $this->scheduleWithPoint($property, DayPattern::WorkDays);

        $crawler = $client->request('GET', '/zeitplan/'.$schedule->getId());

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(5, $crawler->filter('.schedule-week__point'));
    }

    public function testPausingKeepsEverything(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $schedule = $this->scheduleWithPoint($property);

        $path = '/zeitplan/'.$schedule->getId().'/umschalten';
        $crawler = $client->request('GET', '/zeitplan/'.$schedule->getId());
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        $paused = $this->schedules()->findFor($property)[0];

        self::assertFalse($paused->isActive());
        // Anhalten ist kein Löschen.
        self::assertCount(1, $paused->getEntries());
    }

    public function testAScheduleCanBeRenamedWithoutLosingItsPoints(): void
    {
        // Ein Plan wird umbenannt, weil sich der Anlass geändert hat — nicht der Ablauf.
        // Seine Punkte müssen das überstehen.
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $schedule = $this->scheduleWithPoint($property);

        $crawler = $client->request('GET', '/zeitplan/'.$schedule->getId().'/bearbeiten');
        self::assertResponseIsSuccessful();

        $client->submit($crawler->filter('form')->form(), [
            'heating_schedule[name]' => 'Homeoffice',
        ]);

        self::assertResponseRedirects('/zeitplan/'.$schedule->getId());

        $saved = $this->schedules()->findFor($property)[0];

        self::assertSame('Homeoffice', $saved->getName());
        self::assertCount(1, $saved->getEntries());
    }

    public function testAPointCanBeMovedToAnotherTime(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $schedule = $this->scheduleWithPoint($property);
        $entry = $schedule->getEntries()->first();
        self::assertInstanceOf(ScheduleEntry::class, $entry);

        $crawler = $client->request('GET', '/zeitplan/'.$schedule->getId());
        $token = $crawler->filter('[data-schedule-week-token-value]')->attr('data-schedule-week-token-value');

        $client->request('POST', '/zeitplan/'.$schedule->getId().'/punkt/'.$entry->getId().'/zeit', [
            '_token' => (string) $token,
            'zeit' => '07:15',
        ]);

        self::assertSame(Response::HTTP_NO_CONTENT, $client->getResponse()->getStatusCode());
        self::assertSame('07:15', $this->firstPoint($property)->getTime());
    }

    public function testAnImpossibleTimeIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $schedule = $this->scheduleWithPoint($property);
        $entry = $schedule->getEntries()->first();
        self::assertInstanceOf(ScheduleEntry::class, $entry);

        $crawler = $client->request('GET', '/zeitplan/'.$schedule->getId());
        $token = $crawler->filter('[data-schedule-week-token-value]')->attr('data-schedule-week-token-value');

        $client->request('POST', '/zeitplan/'.$schedule->getId().'/punkt/'.$entry->getId().'/zeit', [
            '_token' => (string) $token,
            'zeit' => '25:99',
        ]);

        self::assertSame(Response::HTTP_BAD_REQUEST, $client->getResponse()->getStatusCode());
        self::assertSame('06:00', $this->firstPoint($property)->getTime());
    }

    public function testAScheduleOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $schedule = $this->scheduleWithPoint($this->createProperty('Zweites Haus'));

        $client->request('GET', '/zeitplan/'.$schedule->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAScheduleCanBeRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $schedule = $this->scheduleWithPoint($property);

        $path = '/zeitplan/'.$schedule->getId().'/entfernen';
        $crawler = $client->request('GET', '/zeitplan/'.$schedule->getId());
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertResponseRedirects('/zeitplan');
        self::assertSame([], $this->schedules()->findFor($property));
    }

    public function testAnActionWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $schedule = $this->scheduleWithPoint($property);

        $client->request('POST', '/zeitplan/'.$schedule->getId().'/entfernen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertCount(1, $this->schedules()->findFor($property));
    }

    /**
     * Der erste Umschaltpunkt des ersten Plans — frisch aus der Datenbank gelesen.
     */
    private function firstPoint(Property $property): ScheduleEntry
    {
        $entry = $this->schedules()->findFor($property)[0]->getEntries()->first();
        self::assertInstanceOf(ScheduleEntry::class, $entry);

        return $entry;
    }

    private function scheduleWithPoint(Property $property, DayPattern $days = DayPattern::Daily): HeatingSchedule
    {
        $schedule = new HeatingSchedule($property, 'Werktags');
        $schedule->addEntry(new ScheduleEntry($days, '06:00', 21.0));
        $this->schedules()->save($schedule);

        return $schedule;
    }

    private function schedules(): HeatingScheduleRepository
    {
        return $this->service(HeatingScheduleRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('plan-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
