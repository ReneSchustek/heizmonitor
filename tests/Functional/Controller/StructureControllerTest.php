<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Unit;
use App\Entity\User;
use App\Enum\RoomColor;
use App\Enum\RoomIcon;
use App\Enum\UserRole;
use App\Repository\BuildingRepository;
use App\Repository\RoomRepository;
use App\Repository\UnitRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gebäude, Einheiten und Räume in der Oberfläche.
 *
 * Zwei Zusagen tragen diese Prüfung: Was Daten trägt, lässt sich nicht entfernen — und
 * die Meldung sagt, was hängt. Und eine selbst gewählte Reihenfolge überlebt das Neuladen.
 */
final class StructureControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testWithoutAPropertyThePageSaysWhatIsMissing(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/struktur');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('struktur-betrachter@example.org'));

        $client->request('GET', '/struktur');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testABuildingCanBeCreated(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/struktur/haus/neu');
        $client->submit($crawler->filter('form')->form(), ['building[name]' => 'Vorderhaus']);

        self::assertResponseRedirects('/struktur/haus');
        self::assertCount(1, $this->service(BuildingRepository::class)->findFor($property));
    }

    public function testAUnitCanBeCreatedWithoutABuilding(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Haus');

        // Objekt → Einheit → Raum muss ohne Umweg über ein Gebäude funktionieren.
        $crawler = $client->request('GET', '/struktur/einheit/neu');
        $client->submit($crawler->filter('form')->form(), ['unit[name]' => 'Erdgeschoss']);

        $units = $this->service(UnitRepository::class)->findFor($property);

        self::assertCount(1, $units);
        self::assertNull($units[0]->getBuilding());
    }

    public function testOnlyBuildingsOfTheOwnPropertyAreOffered(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $mine = $this->createProperty('Meins');
        $this->createBuilding($mine, 'Mein Haus');
        $this->createBuilding($this->createProperty('Fremd'), 'Fremdes Haus');
        $this->choose($client, (int) $mine->getId());

        $crawler = $client->request('GET', '/struktur/einheit/neu');

        // Ein Auswahlfeld, das fremde Gebäude anbietet, legt eine Einheit im falschen Haus an.
        self::assertStringNotContainsString('Fremdes Haus', $crawler->filter('#unit_building')->text());
    }

    public function testARoomCanBeCreated(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');

        $crawler = $client->request('GET', \sprintf('/struktur/raum/neu/%d', (int) $unit->getId()));
        $client->submit($crawler->filter('form')->form(), ['room[name]' => 'Bad']);

        self::assertCount(1, $this->service(RoomRepository::class)->findForUnit($unit));
    }

    public function testEveryFieldOfARoomArrives(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');

        $crawler = $client->request('GET', \sprintf('/struktur/raum/neu/%d', (int) $unit->getId()));
        $client->submit($crawler->filter('form')->form(), [
            'room[name]' => 'Wohnzimmer',
            'room[color]' => 'teal',
            'room[icon]' => 'living_room',
            'room[area]' => '24.50',
        ]);

        $room = $this->service(RoomRepository::class)->findForUnit($unit)[0];

        self::assertSame(RoomColor::Teal, $room->getColor());
        self::assertSame(RoomIcon::LivingRoom, $room->getIcon());
        self::assertSame(24.5, (float) $room->getArea());
    }

    public function testEveryFieldOfAUnitArrives(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Haus');
        $building = $this->createBuilding($property, 'Vorderhaus');

        $crawler = $client->request('GET', '/struktur/einheit/neu');
        $client->submit($crawler->filter('form')->form(), [
            'unit[name]' => 'Erdgeschoss',
            'unit[location]' => 'Erdgeschoss links',
            'unit[area]' => '72.25',
            'unit[building]' => (string) $building->getId(),
        ]);

        $unit = $this->service(UnitRepository::class)->findFor($property)[0];

        self::assertSame('Erdgeschoss links', $unit->getLocation());
        self::assertSame(72.25, (float) $unit->getArea());
        self::assertSame($building->getId(), $unit->getBuilding()?->getId());
    }

    public function testARoomCannotBeCreatedInAForeignUnit(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $mine = $this->createProperty('Meins');
        $foreign = $this->createUnit($this->createProperty('Fremd'), 'Fremde Wohnung');
        $this->choose($client, (int) $mine->getId());

        $client->request('GET', \sprintf('/struktur/raum/neu/%d', (int) $foreign->getId()));

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testTheOverviewLeadsToEachUnitAndNamesItsRooms(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->createRoom($unit, 'Bad');
        $this->createRoom($unit, 'Küche');

        $crawler = $client->request('GET', '/struktur');

        // Kacheln statt Stapel: Die Räume selbst stehen auf der Seite ihrer Einheit.
        self::assertCount(1, $crawler->filter('.tiles .tile'));
        self::assertCount(0, $crawler->filter('.room-list'));
        self::assertCount(
            1,
            $crawler->filter(\sprintf('a[href="/struktur/einheit/%d"]', (int) $unit->getId())),
        );
        self::assertStringContainsString('2', $crawler->filter('.tile .metric')->text());
    }

    public function testAUnitOfAnotherPropertyIsNotReachable(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->createProperty('Erstes Haus');
        $foreign = $this->createUnit($this->createProperty('Zweites Haus'), 'Fremde Wohnung');

        $client->request('GET', '/struktur');
        $client->request('GET', '/struktur/einheit/'.$foreign->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAUnitWithRoomsCannotBeRemoved(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->createRoom($unit, 'Bad');
        $this->createRoom($unit, 'Küche');

        $crawler = $client->request('GET', '/struktur/einheit/'.$unit->getId());

        self::assertCount(0, $crawler->filter(\sprintf('form[action="/struktur/einheit/%d/entfernen"]', (int) $unit->getId())));
        self::assertStringContainsString('2 Räume', $crawler->text());
    }

    public function testTheCheckHappensWhenTheFormIsSubmittedAndNotWhenItIsShown(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');

        // Die Seite wird geladen, solange die Einheit leer ist — die Schaltfläche zum
        // Entfernen steht also da. Erst danach kommt ein Raum dazu.
        $crawler = $client->request('GET', '/struktur/einheit/'.$unit->getId());
        $form = $crawler->filter(\sprintf('form[action="/struktur/einheit/%d/entfernen"]', (int) $unit->getId()))->form();
        $this->createRoom($unit, 'Bad');

        $client->submit($form);
        $crawler = $client->followRedirect();

        // Die Prüfung liegt im Dienst und nicht in der Anzeige: Was seit dem Aufbau der
        // Seite dazugekommen ist, zählt trotzdem.
        self::assertStringContainsString('1 Raum', $crawler->filter('.notice--error')->text());
        self::assertCount(1, $this->service(UnitRepository::class)->findFor($property));
    }

    public function testAUnitWithRoomsCanBeDeactivated(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->createRoom($unit, 'Bad');

        // Was sich nicht entfernen lässt, lässt sich abschalten. So steht der Benutzer
        // nicht vor einer Sackgasse.
        $crawler = $client->request('GET', '/struktur/einheit/'.$unit->getId());
        $client->submit($crawler->filter(\sprintf('form[action="/struktur/einheit/%d/zustand"]', (int) $unit->getId()))->form());

        $reloaded = $this->service(UnitRepository::class)->findFor($unit->getProperty());

        self::assertFalse($reloaded[0]->isActive());
    }

    public function testAnEmptyUnitCanBeRemoved(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Leer');

        $crawler = $client->request('GET', '/struktur/einheit/'.$unit->getId());
        $client->submit($crawler->filter(\sprintf('form[action="/struktur/einheit/%d/entfernen"]', (int) $unit->getId()))->form());

        self::assertResponseRedirects('/struktur');
        self::assertSame([], $this->service(UnitRepository::class)->findFor($property));
    }

    public function testTheOrderSurvivesAReload(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $first = $this->createRoom($unit, 'Zuerst');
        $second = $this->createRoom($unit, 'Danach');

        $this->reorder($client, $unit, [(int) $second->getId(), (int) $first->getId()]);

        $names = $this->roomNames($unit);

        self::assertSame(['Danach', 'Zuerst'], $names);
    }

    public function testAForeignRoomIsSkippedWhileSorting(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Meins');
        $unit = $this->createUnit($property, 'Wohnung');
        $mine = $this->createRoom($unit, 'Meiner');
        $foreign = $this->createRoom($this->createUnit($this->createProperty('Fremd'), 'Fremde'), 'Fremder');
        $this->choose($client, (int) $property->getId());

        $this->reorder($client, $unit, [(int) $foreign->getId(), (int) $mine->getId()]);

        // Der fremde Raum wird übergangen, der eigene trotzdem sortiert.
        self::assertSame(['Meiner'], $this->roomNames($unit));
    }

    /**
     * Wählt ausdrücklich ein Objekt. Ohne diese Wahl gilt das erste nach Namen — und das
     * ist in einem Test mit zwei Objekten selten das gemeinte.
     */
    private function choose(KernelBrowser $client, int $id): void
    {
        $crawler = $client->request('GET', '/struktur');
        $token = (string) $crawler->filter('.sidebar__property input[name="_token"]')->attr('value');

        $client->request('POST', '/objekte/wahl', ['_token' => $token, 'property' => $id]);
    }

    /**
     * @param list<int> $ids
     */
    private function reorder(KernelBrowser $client, Unit $unit, array $ids): void
    {
        $crawler = $client->request('GET', '/struktur/einheit/'.$unit->getId());
        $token = (string) $crawler->filter('.room-list')->attr('data-sortable-token-value');

        $client->request('POST', '/struktur/raum/reihenfolge', ['_token' => $token, 'room' => $ids]);

        self::assertResponseIsSuccessful();
    }

    /**
     * @return list<string>
     */
    private function roomNames(Unit $unit): array
    {
        return array_map(
            static fn ($room): string => $room->getName(),
            $this->service(RoomRepository::class)->findForUnit($unit),
        );
    }

    private function administrator(): User
    {
        return $this->createUser('struktur-verwalter@example.org', UserRole::Admin);
    }
}
