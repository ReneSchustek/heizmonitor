<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\CostKind;
use App\Enum\MeasurementMetric;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Startseite.
 *
 * Sie ist die meistbesuchte Seite und die einzige, die jeder sieht. Geprüft wird deshalb
 * nicht nur, dass sie etwas anzeigt, sondern vor allem, was sie nicht anzeigt: keinen
 * alten Wert als aktuellen, keinen gemittelten Sollwert, keine erfundene Zahl.
 */
final class DashboardControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testSendsAnUnknownVisitorToTheLoginPage(): void
    {
        $client = self::createClient();
        $this->createUser('someone@example.org');

        $client->request('GET', '/');

        self::assertResponseRedirects('http://localhost/anmelden');
    }

    public function testLeavesTheHealthEndpointOpen(): void
    {
        // Ein Überwachungsdienst kann sich nicht anmelden. Der Endpunkt verrät auch nichts.
        $client = self::createClient();
        $this->createUser('someone@example.org');

        $client->request('GET', '/health');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertSame('{"status":"ok"}', (string) $client->getResponse()->getContent());
    }

    public function testShowsTheOverviewInGerman(): void
    {
        $crawler = $this->signedIn()->request('GET', '/');

        self::assertSame('de', $crawler->filter('html')->attr('lang'));
        self::assertSame('Übersicht', $crawler->filter('h1.page-head__title')->text());
    }

    public function testWithoutAPropertyItSaysWhatIsMissing(): void
    {
        $crawler = $this->signedIn()->request('GET', '/');

        self::assertSame('Noch kein Objekt angelegt', $crawler->filter('.empty-state__title')->text());
    }

    public function testSaysThatNoRoomsExistYetInsteadOfShowingAnEmptyArea(): void
    {
        $client = $this->signedIn();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/');

        self::assertStringContainsString('Noch keine Räume erfasst', $crawler->text());
    }

    public function testARoomShowsTemperatureTargetAndHeatingState(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [
            MeasurementMetric::Temperature->value => 21.4,
            MeasurementMetric::Target->value => 22.0,
            MeasurementMetric::Valve->value => 40.0,
        ]);

        $tile = $client->request('GET', '/')->filter('.tile')->text();

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('Wohnzimmer', $tile);
        self::assertStringContainsString('21,4', $tile);
        self::assertStringContainsString('22,0', $tile);
        self::assertStringContainsString('Heizt', $tile);
        // Der Heizzustand steht als Wort da und nicht nur als Farbe.
        self::assertStringContainsString('Ja', $tile);
    }

    public function testEveryShownValueCarriesItsOrigin(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.0]);

        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('.tile .source'));
        self::assertStringContainsString('gemessen', $crawler->filter('.tile .source')->text());
    }

    public function testTwoThermostatsShowBothTargetsWithoutAveragingThem(): void
    {
        $client = $this->signedIn();
        $first = $this->deviceInRoom('Wohnzimmer');
        $second = $this->addDevice($first, 'fake-2');
        $this->write($first, [MeasurementMetric::Temperature->value => 20.0, MeasurementMetric::Target->value => 18.0]);
        $this->write($second, [MeasurementMetric::Temperature->value => 22.0, MeasurementMetric::Target->value => 22.0]);

        $tile = $client->request('GET', '/')->filter('.tile')->text();

        // Zwei Vorgaben, zwei Zahlen — und kein „20,0" als erfundene Mitte.
        self::assertStringContainsString('18,0', $tile);
        self::assertStringContainsString('22,0', $tile);
        self::assertStringContainsString('verschiedene Sollwerte', $tile);
    }

    public function testAnOldValueIsNotShownAsACurrentOne(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.4], '-3 hours');

        $tile = $client->request('GET', '/')->filter('.tile')->text();

        // Die Zahl von vorhin sähe aus wie eine von jetzt. Also steht sie nicht da.
        self::assertStringNotContainsString('21,4', $tile);
        self::assertStringContainsString('kein Wert', $tile);
    }

    public function testARoomWithoutADeviceSaysSo(): void
    {
        $client = $this->signedIn();
        $property = $this->createProperty('Haus');
        $this->createRoom($this->createUnit($property, 'Wohnung'), 'Abstellkammer');

        $tile = $client->request('GET', '/')->filter('.tile')->text();

        self::assertStringContainsString('noch kein Gerät zugeordnet', $tile);
    }

    public function testABrokenConnectionIsReportedAtTheTop(): void
    {
        $client = $this->administrator();
        $device = $this->deviceInRoom('Wohnzimmer');
        $connection = $device->getConnection();
        $connection->succeeded(new \DateTimeImmutable('-1 minute'));
        $connection->failed('Kein Weg dorthin.', 1);
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('.notice--error'));
        self::assertStringContainsString('gestört', $crawler->filter('.notice--error')->text());
    }

    public function testAPollThatStoppedIsReportedEvenThoughTheTilesLookFine(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $connection = $device->getConnection();
        $connection->succeeded(new \DateTimeImmutable('-3 hours'));
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $crawler = $client->request('GET', '/');

        self::assertGreaterThan(0, $crawler->filter('.notice--warn')->count());
        self::assertStringContainsString('kam kein Wert mehr an', $crawler->filter('.notice--warn')->first()->text());

        // Neben dem Wort steht, woraus es sich ergibt.
        self::assertStringContainsString('Abfrage', $client->request('GET', '/')->filter('.overview__reasons')->text());
    }

    public function testAWeakBatteryIsReported(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $device->setBattery(7);
        $this->service(SmartHomeDeviceRepository::class)->save($device);
        // Ohne Störung: Die Warnung darf nicht an einer stehenden Abfrage hängen.
        $connection = $device->getConnection();
        $connection->succeeded(new \DateTimeImmutable());
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $text = $client->request('GET', '/')->text();

        self::assertStringContainsString('Die Batterie von', $text);
        self::assertStringContainsString('7', $text);
    }

    public function testTheBillingSectionShowsAnEmptyStateAndNoInventedNumber(): void
    {
        $client = $this->signedIn();
        $this->deviceInRoom('Wohnzimmer');

        $text = $client->request('GET', '/')->text();

        self::assertStringContainsString('Noch keine Abrechnungsperiode angelegt', $text);
        // Kein „0 €" und kein Strich, wo eine Zahl stünde.
        self::assertStringNotContainsString('0 €', $text);
    }

    public function testAClosedYearIsNotTheSameAsNoYearAtAll(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $unit = $this->createUnit($device->getConnection()->getProperty(), 'Wohnung');

        $this->service(BillingPeriodRepository::class)->save(new BillingPeriod(
            $unit,
            'Abrechnung 2025',
            new \DateTimeImmutable('-14 months'),
            new \DateTimeImmutable('-2 months'),
        ));

        $text = $client->request('GET', '/')->text();

        // Wer ein abgeschlossenes Jahr führt, hat eine Periode angelegt — sie läuft nur
        // gerade nicht. Die andere Auskunft wäre schlicht falsch.
        self::assertStringContainsString('Zurzeit läuft keine Abrechnungsperiode', $text);
        self::assertStringNotContainsString('Noch keine Abrechnungsperiode angelegt', $text);
    }

    public function testTheBillingSectionShowsCostsAndInstalmentsButNoForecast(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $property = $device->getConnection()->getProperty();
        $unit = $this->createUnit($property, 'Wohnung');

        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2026',
            new \DateTimeImmutable('-2 months'),
            new \DateTimeImmutable('+2 months'),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        $category = new CostCategory($property, 'Wartung', CostKind::Base);
        $this->service(CostCategoryRepository::class)->save($category);
        $this->service(CostRepository::class)->save(new Cost($period, $category, 'Wartung', Money::of('321.00', 'EUR')));

        $text = $client->request('GET', '/')->text();

        self::assertStringContainsString('Abrechnung 2026', $text);
        self::assertStringContainsString('321', $text);
        // Ohne Zwischenablesung und ohne Vorperiode lässt sich nichts hochrechnen. Dann steht
        // dort, dass es keine gibt: Eine Zahl, die aussieht wie eine Abrechnung, wäre keine.
        self::assertStringContainsString('Keine Hochrechnung', $text);
    }

    public function testTheTilesCanBeFetchedOnTheirOwnForRefreshing(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.4]);

        $crawler = $client->request('GET', '/kacheln');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.tile'));
        // Nur der Ausschnitt, kein zweites Seitengerüst.
        self::assertCount(0, $crawler->filter('.sidebar'));
    }

    public function testAViewerReachesTheRoomDetailFromTheTile(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $room = $device->getRoom();
        self::assertInstanceOf(Room::class, $room);

        $crawler = $client->request('GET', '/');

        // Das Raumdetail ist eine Auswertung und keine Verwaltung: Ein Betrachter darf
        // dorthin. Der Verweis sitzt im Titel und nicht auf der ganzen Kachel: Die trägt für
        // die Schnellaktionen ein Ankreuzfeld, und ein Verweis darf keines enthalten.
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertSame('/raum/'.$room->getId(), $crawler->filter('a.tile__title')->attr('href'));
    }

    public function testOffersASkipLinkAsTheFirstFocusableElement(): void
    {
        $crawler = $this->signedIn()->request('GET', '/');

        $skip = $crawler->filter('body a')->first();

        self::assertSame('Zum Inhalt springen', $skip->text());
        self::assertSame('#content', $skip->attr('href'));
        self::assertCount(1, $crawler->filter('#content'));
    }

    public function testMarksTheCurrentSectionForScreenReadersAsWell(): void
    {
        $crawler = $this->signedIn()->request('GET', '/');

        $active = $crawler->filter('.sidebar__link--active');

        self::assertCount(1, $active);
        self::assertSame('page', $active->attr('aria-current'));
    }

    public function testTheOverviewComesFirstAndTheRoomsBeforeTheCharts(): void
    {
        $client = $this->signedIn();
        $this->deviceInRoom('Wohnzimmer');

        $crawler = $client->request('GET', '/');
        $html = $crawler->filter('main')->html();

        self::assertCount(1, $crawler->filter('.overview .overview__level'));
        self::assertLessThan(strpos($html, 'data-live-values-url-value'), strpos($html, 'overview__level'));
        self::assertLessThan(strpos($html, 'dashboard-period'), strpos($html, 'data-live-values-url-value'));
    }

    public function testTheSmallScreenPreparationIsWiredUp(): void
    {
        $client = $this->signedIn();
        $this->deviceInRoom('Wohnzimmer');

        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('main[data-controller="small-screen"]'));
        self::assertCount(1, $crawler->filter('details[data-closed-on-small]'));
    }

    public function testTheMenuOpensBehindAHamburgerWithoutJavaScript(): void
    {
        $crawler = $this->signedIn()->request('GET', '/');

        // Beschriftung und Ankreuzfeld gehören zusammen, und das Menü folgt dem Feld im selben
        // Elternelement: Darauf baut die Regel im Stylesheet, die es auf schmalen Bildschirmen öffnet.
        self::assertCount(1, $crawler->filter('label.sidebar__hamburger[for="sidebar-toggle"] svg'));
        self::assertCount(1, $crawler->filter('.sidebar > input#sidebar-toggle ~ .sidebar__panel .sidebar__nav'));
        self::assertStringContainsString('Menü', $crawler->filter('label.sidebar__hamburger')->text());
    }

    public function testStaysLightWhenNobodyHasChosen(): void
    {
        $crawler = $this->signedIn()->request('GET', '/');

        self::assertNull($crawler->filter('html')->attr('data-theme'));
    }

    public function testTakesTheChosenPeriodFromTheAddressBar(): void
    {
        // Ein Bild, das sich nicht weitergeben lässt, ist die halbe Übersicht.
        $client = $this->signedIn();
        $this->deviceInRoom('Bad');

        $crawler = $client->request('GET', '/?zeitraum=30t');

        self::assertSame('30t', $crawler->filter('#dashboard-period option[selected]')->attr('value'));
    }

    public function testFallsBackToTheDefaultPeriodInsteadOfFailing(): void
    {
        // Eine Adresse aus einem alten Lesezeichen soll etwas zeigen und keine Fehlerseite.
        $client = $this->signedIn();
        $this->deviceInRoom('Bad');

        $crawler = $client->request('GET', '/?zeitraum=unfug');

        self::assertResponseIsSuccessful();
        self::assertSame('7t', $crawler->filter('#dashboard-period option[selected]')->attr('value'));
    }

    public function testSaysThatNoValueIsKnownInsteadOfShowingAZero(): void
    {
        // An der sichtbarsten Stelle der Anwendung wäre eine erfundene Zahl der teuerste
        // Platz für den billigsten Fehler.
        $client = $this->signedIn();
        $this->deviceInRoom('Bad');

        $crawler = $client->request('GET', '/');

        self::assertStringContainsString('Für diesen Zeitraum liegt kein Wert vor.', $crawler->filter('.metrics')->text());
    }

    public function testSaysWhyThereIsNoScatterWithoutWeatherData(): void
    {
        $client = $this->signedIn();
        $this->deviceInRoom('Bad');

        $crawler = $client->request('GET', '/');

        self::assertStringContainsString('Ohne Wetterdaten', $crawler->text());
    }

    public function testShowsNoOutliersForASingleRoom(): void
    {
        // Ein Median aus einer Zahl findet keinen Ausreißer.
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Bad');
        $this->write($device, [MeasurementMetric::Temperature->value => 21.0]);

        $crawler = $client->request('GET', '/');

        self::assertCount(0, $crawler->filter('.outliers'));
    }

    /**
     * @param array<string, float> $values
     */
    private function write(SmartHomeDevice $device, array $values, string $moment = '-1 minute'): void
    {
        $measuredAt = new \DateTimeImmutable($moment);
        $measurements = [];

        foreach ($values as $metric => $value) {
            $measurements[] = new Measurement($device, $measuredAt, MeasurementMetric::from($metric), $value);
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function addDevice(SmartHomeDevice $first, string $externalId): SmartHomeDevice
    {
        $device = $this->service(DeviceDiscovery::class)->adopt($first->getConnection(), [$externalId => null])[0];
        $device->setRoom($first->getRoom());
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        return $device;
    }

    private function deviceInRoom(string $name, ?Property $property = null): SmartHomeDevice
    {
        $property ??= $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), $name);

        $connection = new SmartHomeConnection(
            $property,
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $device->setRoom($room);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        return $device;
    }

    private function signedIn(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('overview@example.org'));

        return $client;
    }

    private function administrator(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('overview-admin@example.org', UserRole::Admin));

        return $client;
    }
}
