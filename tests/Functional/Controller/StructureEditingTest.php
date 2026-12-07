<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Room;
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
 * Gebäude, Einheiten und Räume ändern, abschalten und entfernen.
 *
 * Deaktivieren statt Löschen ist der Weg für alles, woran etwas hängt. Ein
 * abgeschalteter Raum verschwindet aus der Gegenwart und bleibt in jeder Auswertung der
 * Vergangenheit vollständig sichtbar.
 */
final class StructureEditingTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testABuildingIsRenamed(): void
    {
        $client = $this->administratorClient();
        $building = $this->createBuilding($this->createProperty('Haus'), 'Vorderhaus');

        $crawler = $client->request('GET', '/struktur/haus/'.$building->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), ['building[name]' => 'Hinterhaus']);

        self::assertResponseRedirects('/struktur/haus');
        self::assertSame('Hinterhaus', $this->service(BuildingRepository::class)->find($building->getId())?->getName());
    }

    public function testABlankNameIsReportedAtTheField(): void
    {
        $client = $this->administratorClient();
        $building = $this->createBuilding($this->createProperty('Haus'), 'Vorderhaus');

        $crawler = $client->request('GET', '/struktur/haus/'.$building->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), ['building[name]' => '   ']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('Vorderhaus', $this->service(BuildingRepository::class)->find($building->getId())?->getName());
    }

    public function testABuildingIsSwitchedOffAndOnAgain(): void
    {
        $client = $this->administratorClient();
        $building = $this->createBuilding($this->createProperty('Haus'), 'Vorderhaus');

        $this->post($client, '/struktur/haus', '/struktur/haus/'.$building->getId().'/zustand');
        self::assertFalse($this->service(BuildingRepository::class)->find($building->getId())?->isActive());

        $this->post($client, '/struktur/haus', '/struktur/haus/'.$building->getId().'/zustand');
        self::assertTrue($this->service(BuildingRepository::class)->find($building->getId())?->isActive());
    }

    public function testAnEmptyBuildingIsRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $building = $this->createBuilding($property, 'Vorderhaus');

        $this->post($client, '/struktur/haus', '/struktur/haus/'.$building->getId().'/entfernen');

        self::assertSame([], $this->service(BuildingRepository::class)->findFor($property));
    }

    public function testABuildingWithAUnitOffersNoRemoval(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $building = $this->createBuilding($property, 'Vorderhaus');
        $this->createUnit($property, 'Wohnung', $building);

        $crawler = $client->request('GET', '/struktur/haus');

        // Die Auskunft steht vorher da, nicht hinterher als Fehlschlag.
        self::assertCount(0, $crawler->filter('form[action="/struktur/haus/'.$building->getId().'/entfernen"]'));
        self::assertStringContainsString('Nicht entfernbar', $crawler->text());
    }

    public function testABuildingThatFillsUpWhileThePageIsOpenStays(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $building = $this->createBuilding($property, 'Vorderhaus');

        // Die Seite steht offen, solange das Gebäude noch leer ist.
        $crawler = $client->request('GET', '/struktur/haus');
        $path = '/struktur/haus/'.$building->getId().'/entfernen';
        $token = (string) $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        // Inzwischen legt jemand eine Einheit an.
        $this->createUnit($property, 'Wohnung', $building);

        $client->request('POST', $path, ['_token' => $token]);

        // Der Controller weist ab, obwohl das Formular es angeboten hat.
        self::assertCount(1, $this->service(BuildingRepository::class)->findFor($property));
    }

    public function testAUnitIsRenamedAndSwitchedOff(): void
    {
        $client = $this->administratorClient();
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');

        $crawler = $client->request('GET', '/struktur/einheit/'.$unit->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), ['unit[name]' => 'Dachgeschoss']);

        self::assertSame('Dachgeschoss', $this->service(UnitRepository::class)->find($unit->getId())?->getName());

        $this->post($client, '/struktur/einheit/'.$unit->getId(), '/struktur/einheit/'.$unit->getId().'/zustand');

        self::assertFalse($this->service(UnitRepository::class)->find($unit->getId())?->isActive());
    }

    public function testAUnitThatFillsUpWhileThePageIsOpenStays(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');

        $crawler = $client->request('GET', '/struktur/einheit/'.$unit->getId());
        $path = '/struktur/einheit/'.$unit->getId().'/entfernen';
        $token = (string) $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $this->createRoom($unit, 'Wohnzimmer');

        $client->request('POST', $path, ['_token' => $token]);

        self::assertCount(1, $this->service(UnitRepository::class)->findFor($property));
    }

    public function testARoomIsRenamedSwitchedOffAndRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');

        $crawler = $client->request('GET', '/struktur/raum/'.$room->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), ['room[name]' => 'Esszimmer']);

        self::assertSame('Esszimmer', $this->service(RoomRepository::class)->find($room->getId())?->getName());

        $this->post($client, '/struktur/einheit/'.$room->getUnit()->getId(), '/struktur/raum/'.$room->getId().'/zustand');
        self::assertFalse($this->service(RoomRepository::class)->find($room->getId())?->isActive());

        // Ohne anhängende Werte lässt sich ein Raum entfernen.
        $this->post($client, '/struktur/einheit/'.$room->getUnit()->getId(), '/struktur/raum/'.$room->getId().'/entfernen');
        self::assertSame([], $this->service(RoomRepository::class)->findFor($property));
    }

    public function testANewRoomNeedsAUnitOfTheChosenProperty(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $foreign = $this->createUnit($this->createProperty('Zweites Haus'), 'Wohnung');

        $client->request('GET', '/struktur/raum/neu/'.$foreign->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testARoomIsCreatedInItsUnit(): void
    {
        $client = $this->administratorClient();
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');

        $crawler = $client->request('GET', '/struktur/raum/neu/'.$unit->getId());
        $client->submit($crawler->filter('form')->form(), ['room[name]' => 'Bad']);

        // Ein neuer Raum führt dorthin, wo er steht: auf die Seite seiner Einheit.
        self::assertResponseRedirects('/struktur/einheit/'.$unit->getId());
        self::assertSame(['Bad'], array_map(
            static fn (Room $room): string => $room->getName(),
            $this->service(RoomRepository::class)->findForUnit($unit),
        ));
    }

    /**
     * Schickt ein Formular der Strukturseite ab — mit der Marke, die dort steht.
     *
     * Die Marke wird nicht erzeugt, sondern gelesen: Eine selbst gebaute Marke prüfte nur,
     * dass zwei Testzeilen zueinander passen. Die Seite steht mit dabei, weil jedes
     * Formular dort steht, wo sein Gegenstand steht.
     */
    private function post(KernelBrowser $client, string $page, string $path): void
    {
        $crawler = $client->request('GET', $page);
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]');

        self::assertGreaterThan(0, $token->count(), 'Die Seite zeigt dieses Formular nicht.');

        $client->request('POST', $path, ['_token' => (string) $token->attr('value')]);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('struktur-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
