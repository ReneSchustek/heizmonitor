<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\DeviceGroup;
use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\BillingPeriodRepository;
use App\Repository\DeviceGroupRepository;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Grenze zwischen zwei Objekten.
 *
 * Ein Datensatz eines anderen Objekts ist für diese Sitzung nicht vorhanden. Die
 * Zugriffsregel prüft die Rolle, nicht das Objekt; ohne diese zweite Prüfung genügte eine
 * geratene Kennung in der Adresszeile, um in einer fremden Wohnung zu bearbeiten, zu
 * löschen oder abzuschalten.
 *
 * Geprüft wird eine Adresse je Verwaltungsbereich. Sie alle benutzen dieselbe Prüfung; eine
 * Prüfung je Adresse wäre dieselbe Zusicherung vielfach.
 */
final class PropertyBoundaryTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testARoomOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($this->createProperty('Zweites Haus'), 'Wohnung'), 'Wohnzimmer');

        $client->request('GET', '/struktur/raum/'.$room->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAUnitOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $unit = $this->createUnit($this->createProperty('Zweites Haus'), 'Wohnung');

        $client->request('GET', '/struktur/einheit/'.$unit->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testABuildingOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $building = $this->createBuilding($this->createProperty('Zweites Haus'), 'Vorderhaus');

        $client->request('GET', '/struktur/haus/'.$building->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAConnectionOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $connection = $this->connection($this->createProperty('Zweites Haus'));

        $client->request('GET', '/verbindungen/'.$connection->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testADeviceOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $connection = $this->connection($this->createProperty('Zweites Haus'));
        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];

        $client->request('GET', '/technik/'.$device->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAGroupOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $group = new DeviceGroup($this->createProperty('Zweites Haus'), 'Erdgeschoss');
        $this->service(DeviceGroupRepository::class)->save($group);

        $client->request('GET', '/gruppen/'.$group->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testARoomDetailOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($this->createProperty('Zweites Haus'), 'Wohnung'), 'Wohnzimmer');

        $client->request('GET', '/raum/'.$room->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAMeterDeviceOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $unit = $this->createUnit($this->createProperty('Zweites Haus'), 'Wohnung');
        $device = new MeterDevice($unit, '11654649', MeterKind::HeatCostAllocator);
        $this->service(MeterDeviceRepository::class)->save($device);

        $client->request('GET', '/abrechnung/erfassung/'.$device->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testReadingsOfAPeriodOfAnotherPropertyAreNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $unit = $this->createUnit($this->createProperty('Zweites Haus'), 'Wohnung');
        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testADeviceChangeOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $unit = $this->createUnit($this->createProperty('Zweites Haus'), 'Wohnung');
        $devices = $this->service(MeterDeviceRepository::class);
        $removed = new MeterDevice($unit, '11654649', MeterKind::HeatCostAllocator);
        $installed = new MeterDevice($unit, '21956341', MeterKind::HeatCostAllocator);
        $devices->save($removed);
        $devices->save($installed);
        $change = new DeviceHistory($removed, $installed, new \DateTimeImmutable('2025-05-13'));
        $this->service(DeviceHistoryRepository::class)->save($change);

        $client->request('GET', '/abrechnung/wechsel/'.$change->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testTheOwnPropertyStaysReachable(): void
    {
        $client = $this->administratorClient();
        $room = $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');

        $client->request('GET', '/struktur/raum/'.$room->getId().'/bearbeiten');

        // Die Prüfung darf nicht mehr aussperren, als sie soll.
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    private function connection(Property $property): SmartHomeConnection
    {
        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('grenze-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
