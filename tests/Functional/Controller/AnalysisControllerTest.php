<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Measurement;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Auswertung in der Oberfläche.
 *
 * Zwei Zusagen tragen: Keine Zahl ohne ihre Datengrundlage und ihre Abdeckung — und die
 * Auswahl steht in der Adresszeile, damit sich ein Ergebnis weitergeben lässt.
 */
final class AnalysisControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerMayReadTheAnalysis(): void
    {
        $client = $this->signedIn();

        $client->request('GET', '/auswertung');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysWhatIsMissing(): void
    {
        $client = $this->signedIn();

        $crawler = $client->request('GET', '/auswertung');

        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testItNamesTheDataBasisAndTheCoverage(): void
    {
        $client = $this->signedIn();
        $this->measuredRoom();

        $text = $client->request('GET', '/auswertung?zeitraum=7t')->text();

        // Keine Auswertung ohne Angabe der Grundlage.
        self::assertStringContainsString('Datengrundlage', $text);
        self::assertStringContainsString('Tageskennzahlen', $text);
        self::assertStringContainsString('Abdeckung', $text);
    }

    public function testAThinlyCoveredPeriodIsMarked(): void
    {
        $client = $this->signedIn();
        $this->measuredRoom();

        // Ein Tag mit Werten in dreißig Tagen: Das Mittel steht da, aber nicht ohne Warnung.
        $text = $client->request('GET', '/auswertung?zeitraum=30t')->text();

        self::assertStringContainsString('Dünn belegt', $text);
    }

    public function testTheChoiceIsKeptInTheAddressBar(): void
    {
        $client = $this->signedIn();
        $this->measuredRoom();

        $crawler = $client->request('GET', '/auswertung?zeitraum=vormonat');

        self::assertSame('vormonat', $crawler->filter('#analysis-period option[selected]')->attr('value'));
        // Die Sortierverweise tragen die Auswahl weiter — ein Ergebnis bleibt verlinkbar.
        self::assertStringContainsString('zeitraum=vormonat', (string) $crawler->filter('thead a')->first()->attr('href'));
    }

    public function testTheTableCanBeSortedByHeatingDuration(): void
    {
        $client = $this->signedIn();
        $this->measuredRoom();

        $client->request('GET', '/auswertung?zeitraum=7t&sortierung=heizdauer');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testAnUnusablePeriodFallsBackInsteadOfFailing(): void
    {
        $client = $this->signedIn();
        $this->measuredRoom();

        $crawler = $client->request('GET', '/auswertung?zeitraum=irgendwas');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertSame('7t', $crawler->filter('#analysis-period option[selected]')->attr('value'));
    }

    public function testTheBillingYearsStayHiddenWhileNoPeriodExists(): void
    {
        $client = $this->signedIn();
        $this->measuredRoom();

        $text = $client->request('GET', '/auswertung')->filter('#analysis-period')->text();

        // Ein Menüpunkt, der auf eine leere Auswertung führt, verspricht etwas, das die
        // Anwendung nicht hält.
        self::assertStringNotContainsString('Abrechnungsjahr', $text);
    }

    public function testTheRoomsAreShownWithTheirNumbers(): void
    {
        $client = $this->signedIn();
        $this->measuredRoom();

        $text = $client->request('GET', '/auswertung?zeitraum=7t')->filter('table')->text();

        self::assertStringContainsString('Wohnzimmer', $text);
        self::assertStringContainsString('20,0', $text);
    }

    /**
     * Ein Raum mit Werten von gestern — verdichtet, damit die Auswertung den schnellen Weg
     * nimmt.
     */
    private function measuredRoom(): SmartHomeDevice
    {
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');

        $connection = new SmartHomeConnection(
            $property,
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $room, new \DateTimeImmutable('-2 years'));

        $yesterday = new \DateTimeImmutable('yesterday 08:00', new \DateTimeZone('Europe/Berlin'));
        $measurements = [];

        foreach ([18.0, 20.0, 22.0] as $index => $temperature) {
            $moment = $yesterday->modify(\sprintf('+%d hours', $index));

            $measurements[] = new Measurement($device, $moment, MeasurementMetric::Temperature, $temperature);
            $measurements[] = new Measurement($device, $moment, MeasurementMetric::Target, 21.0);
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
        $this->service(Aggregation::class)->daily($property, $yesterday);

        return $device;
    }

    private function signedIn(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('auswertung@example.org'));

        return $client;
    }
}
