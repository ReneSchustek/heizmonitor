<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\DeviceGroup;
use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\Room;
use App\Enum\UserRole;
use App\Repository\DeviceGroupRepository;
use App\Repository\HeatingScheduleRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die eigenen Gerätegruppen in der Oberfläche.
 *
 * Der Unterschied zwischen einem Raum und einem einzeln aufgezählten Gerät muss dort
 * stehen: Ein Raum in der Gruppe nimmt neue Thermostate von selbst auf, eine Aufzählung
 * nicht.
 */
final class DeviceGroupControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('gruppen-betrachter@example.org'));

        $client->request('GET', '/gruppen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAnEmptyInstallationSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/gruppen');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testAGroupCanBeCreatedWithARoom(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');

        $crawler = $client->request('GET', '/gruppen/neu');
        $client->submit($crawler->filter('form')->form(), [
            'device_group[name]' => 'Erdgeschoss',
            'device_group[rooms]' => [(string) $room->getId()],
        ]);

        self::assertResponseRedirects('/gruppen');

        $groups = $this->service(DeviceGroupRepository::class)->findFor($property);

        self::assertCount(1, $groups);
        self::assertSame('Erdgeschoss', $groups[0]->getName());
        self::assertCount(1, $groups[0]->getRooms());
    }

    public function testTheListSaysThatAGroupWithRoomsFollowsThem(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $this->groupWithRoom($property);

        $text = $client->request('GET', '/gruppen')->text();

        self::assertStringContainsString('Erdgeschoss', $text);
        self::assertStringContainsString('folgt', $text);
        // Und dass diese Gruppen der Anwendung gehören, nicht der Anlage.
        self::assertStringContainsString('keine Übernahme', $text);
    }

    public function testAGroupCanBeRenamedAndRecut(): void
    {
        // Eine Gruppe schneidet das Haus. Zieht jemand um, ändert sich der Schnitt — und
        // nicht die Gruppe als Ganzes.
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $group = new DeviceGroup($property, 'Erdgeschoss');
        $group->addRoom($this->createRoom($unit, 'Wohnzimmer'));
        $this->service(DeviceGroupRepository::class)->save($group);
        $this->createRoom($unit, 'Bad');

        $crawler = $client->request('GET', '/gruppen/'.$group->getId().'/bearbeiten');
        self::assertResponseIsSuccessful();

        // Eine Kästchengruppe wird angehakt, nicht gesetzt: Der Crawler führt jedes
        // Kästchen als eigenes Feld, und ein gesetzter Wert landete sonst im ersten.
        $form = $crawler->filter('form')->form();
        $form['device_group[name]'] = 'Obergeschoss';

        $boxes = $form['device_group[rooms]'];
        \assert(\is_array($boxes));
        \assert($boxes[0] instanceof ChoiceFormField);
        \assert($boxes[1] instanceof ChoiceFormField);
        $boxes[0]->untick();
        $boxes[1]->tick();

        $client->submit($form);

        self::assertResponseRedirects('/gruppen');

        $groups = $this->service(DeviceGroupRepository::class)->findFor($property);

        self::assertCount(1, $groups);
        self::assertSame('Obergeschoss', $groups[0]->getName());
        self::assertCount(1, $groups[0]->getRooms());

        $room = $groups[0]->getRooms()->first();
        self::assertInstanceOf(Room::class, $room);
        self::assertSame('Bad', $room->getName());
    }

    public function testAGroupCanBeRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $group = $this->groupWithRoom($property);

        $crawler = $client->request('GET', '/gruppen');
        $path = '/gruppen/'.$group->getId().'/entfernen';
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertResponseRedirects('/gruppen');
        self::assertSame([], $this->service(DeviceGroupRepository::class)->findFor($property));
    }

    public function testAGroupWithAScheduleStays(): void
    {
        // Der Zeitplan hinge an der Gruppe und verschwände mit ihr.
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $group = $this->groupWithRoom($property);
        $schedule = new HeatingSchedule($property, 'Werktags');
        $schedule->setGroup($group);
        $this->service(HeatingScheduleRepository::class)->save($schedule);

        $path = '/gruppen/'.$group->getId().'/entfernen';
        $token = $client->request('GET', '/gruppen')->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');
        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertCount(1, $this->service(DeviceGroupRepository::class)->findFor($property));
        self::assertCount(1, $this->service(HeatingScheduleRepository::class)->findFor($property));
    }

    public function testAnActionWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $group = $this->groupWithRoom($property);

        $client->request('POST', '/gruppen/'.$group->getId().'/entfernen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertCount(1, $this->service(DeviceGroupRepository::class)->findFor($property));
    }

    private function groupWithRoom(Property $property): DeviceGroup
    {
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');
        self::assertInstanceOf(Room::class, $room);

        $group = new DeviceGroup($property, 'Erdgeschoss');
        $group->addRoom($room);
        $this->service(DeviceGroupRepository::class)->save($group);

        return $group;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('gruppen-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
