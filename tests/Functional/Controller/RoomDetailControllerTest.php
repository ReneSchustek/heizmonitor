<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\Measurement;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\MeasurementMetric;
use App\Enum\MeterKind;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\BillingPeriodRepository;
use App\Repository\MeasurementRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\HeatingIntervals;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Raumdetailseite.
 *
 * Sie ist die Seite, auf der man landet, wenn man wissen will, was los ist. Geprüft wird
 * deshalb der Zusammenhang: Zustand, Verlauf, Zahlen, Vorjahr, Intervalle — und wo eine
 * Grundlage fehlt, eine Erklärung statt einer erfundenen Zahl.
 */
final class RoomDetailControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerMayOpenIt(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();

        $client->request('GET', '/raum/'.$room->getId());

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testTheHistoryShowsChartMetricsAndIntervals(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();

        $crawler = $client->request('GET', '/raum/'.$room->getId().'/verlauf?zeitraum=gestern');
        $text = $crawler->text();

        self::assertStringContainsString('Wohnzimmer', $text);
        self::assertStringContainsString('Verlauf', $text);
        self::assertStringContainsString('Kennzahlen im Zeitraum', $text);
        self::assertStringContainsString('Heizintervalle im Zeitraum', $text);
        self::assertCount(1, $crawler->filter('.chart--course'));
    }

    public function testTheStateCarriesNeitherChartNorPeriodChoice(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();

        $crawler = $client->request('GET', '/raum/'.$room->getId());

        // Die Zeitraumwahl betrifft den Verlauf. Auf der Zustandsseite lüde sie Zustand und
        // Abrechnung mit, die beide nichts davon haben.
        self::assertCount(0, $crawler->filter('.chart--course'));
        self::assertCount(0, $crawler->filter('#room-period'));
        self::assertStringContainsString('Zustand', $crawler->filter('.section-label')->first()->text());
        // Der Weg zu den beiden anderen Seiten steht auf jeder von ihnen.
        self::assertCount(3, $crawler->filter('.subnav__link'));
    }

    public function testTheChartLinesAreDrawnAndTheirValuesListed(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();

        $crawler = $client->request('GET', '/raum/'.$room->getId().'/verlauf?zeitraum=gestern');

        // Zwei Linien: gemessene Temperatur und Sollwert.
        self::assertCount(2, $crawler->filter('.chart__line'));
        // Dieselben Werte stehen als Tabelle darunter — für jede Sprachausgabe lesbar.
        self::assertCount(6, $crawler->filter('details table tbody tr'));
    }

    public function testAGapIsDrawnAsAGap(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();
        $device = $this->service(SmartHomeDeviceRepository::class)->findForRoom($room)[0];
        $this->write($device, 'yesterday 20:00', [21.0]);

        $crawler = $client->request('GET', '/raum/'.$room->getId().'/verlauf?zeitraum=gestern');

        // Zwei Abschnitte je Reihe statt einer durchgezogenen Linie über zwölf Stunden.
        self::assertCount(4, $crawler->filter('.chart__line'));
    }

    public function testTheChosenPeriodStandsInItsOwnControl(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();

        $crawler = $client->request(
            'GET',
            '/raum/'.$room->getId().'/verlauf?zeitraum=frei&von=2026-01-01&bis=2026-01-15',
        );

        // Der Aufruf nimmt einen frei gewählten Zeitraum an. Ohne die beiden Datumsfelder
        // stünde in der Auswahl die erste Stufe, während darunter ein anderer Zeitraum
        // gezeichnet wäre — die Auswahl sagte dann etwas anderes als das Bild.
        self::assertSame('frei', $crawler->filter('#room-period option[selected]')->attr('value'));
        self::assertSame('2026-01-01', $crawler->filter('#room-period-from')->attr('value'));
        self::assertSame('2026-01-15', $crawler->filter('#room-period-until')->attr('value'));
    }

    public function testTheResolutionIsNamed(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();
        // Für den langen Zeitraum trägt die Verdichtung die Zeichnung.
        $this->service(Aggregation::class)->daily($room->getProperty(), new \DateTimeImmutable('yesterday'));

        $day = $client->request('GET', '/raum/'.$room->getId().'/verlauf?zeitraum=gestern')->text();
        $month = $client->request('GET', '/raum/'.$room->getId().'/verlauf?zeitraum=30t')->text();

        // Wer zwei Zeiträume nebeneinanderhält, soll wissen, dass der eine aus Messpunkten
        // und der andere aus Tagesmitteln gezeichnet ist.
        self::assertStringContainsString('jeder Messpunkt einzeln', $day);
        self::assertStringContainsString('Tageswerte aus der Verdichtung', $month);
    }

    public function testTheHeatingIntervalIsListedWithItsStage(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();
        $device = $this->service(SmartHomeDeviceRepository::class)->findForRoom($room)[0];
        $this->writeValves($device);
        // Über feste Grenzen und nicht über `refresh()`: Das rechnet einen Tag ab jetzt
        // zurück und ließe die Werte von gestern Morgen je nach Uhrzeit des Laufs außen
        // vor — der Test wäre dann grün, ohne je ein Intervall gesehen zu haben.
        $this->service(HeatingIntervals::class)->rebuild(
            $device,
            new \DateTimeImmutable('yesterday 00:00', new \DateTimeZone('Europe/Berlin')),
        );

        $crawler = $client->request('GET', '/raum/'.$room->getId().'/verlauf?zeitraum=gestern');

        // Das Intervall steht in der Liste, und daneben steht, woran es erkannt wurde.
        // Die letzte Tabelle der Seite ist die der Intervalle; davor steht die des Verlaufs.
        $listed = $crawler->filter('table')->last();

        self::assertCount(1, $listed->filter('tbody tr'));
        self::assertStringContainsString('Ventilstellung', $listed->text());
    }

    public function testTheEmptySectionsExplainThemselvesWithoutInventedNumbers(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();

        $history = $client->request('GET', '/raum/'.$room->getId().'/verlauf')->text();
        $billing = $client->request('GET', '/raum/'.$room->getId().'/abrechnung')->text();

        // Der Abrechnungsbereich ist gefüllt, sobald es Erfassungsgeräte gibt. Ohne eines
        // sagt er, warum er leer ist — und zwar so, dass daraus eine Handlung folgt.
        self::assertStringContainsString('Diesem Raum ist kein Erfassungsgerät zugeordnet', $billing);
        self::assertStringContainsString('Kein Vergleich mit dem Vorjahr', $history);
        self::assertStringNotContainsString('0 €', $billing);
    }

    public function testTheSameDayOneYearBeforeStandsBesideTheChosenOne(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();
        $device = $this->service(SmartHomeDeviceRepository::class)->findForRoom($room)[0];
        $lastYear = new \DateTimeImmutable('yesterday 08:00', new \DateTimeZone('Europe/Berlin'))->modify('-1 year');
        $this->write($device, $lastYear->format('Y-m-d H:i'), [19.0, 19.0, 19.0]);

        foreach ([new \DateTimeImmutable('yesterday'), $lastYear] as $day) {
            $this->service(Aggregation::class)->daily($room->getProperty(), $day);
        }

        $table = $client->request('GET', '/raum/'.$room->getId().'/verlauf?zeitraum=gestern')->filter('.year-comparison')->text();

        self::assertStringContainsString('19,0', $table);
        self::assertStringContainsString('20,5', $table);
    }

    public function testAViewerGetsNoLinkIntoTheAdministration(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();
        $this->meter($room->getUnit(), '11654649', $room);

        $crawler = $client->request('GET', '/raum/'.$room->getId().'/abrechnung');

        self::assertCount(0, $crawler->filter('.card a'));
    }

    public function testARoomWithoutValuesSaysSoInsteadOfDrawingALine(): void
    {
        $client = $this->signedIn();
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Abstellkammer');

        $crawler = $client->request('GET', '/raum/'.$room->getId().'/verlauf');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter('.chart--course'));
        self::assertStringContainsString('kein Verlauf', $crawler->text());
    }

    /**
     * @param list<float> $temperatures
     */
    private function write(SmartHomeDevice $device, string $start, array $temperatures): void
    {
        $moment = new \DateTimeImmutable($start, new \DateTimeZone('Europe/Berlin'));
        $measurements = [];

        foreach ($temperatures as $index => $temperature) {
            $at = $moment->modify(\sprintf('+%d minutes', $index * 5));

            $measurements[] = new Measurement($device, $at, MeasurementMetric::Temperature, $temperature);
            $measurements[] = new Measurement($device, $at, MeasurementMetric::Target, 21.0);
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function writeValves(SmartHomeDevice $device): void
    {
        $moment = new \DateTimeImmutable('yesterday 08:00', new \DateTimeZone('Europe/Berlin'));
        $measurements = [];

        foreach ([0.0, 60.0, 60.0, 60.0, 0.0] as $index => $valve) {
            $measurements[] = new Measurement(
                $device,
                $moment->modify(\sprintf('+%d minutes', $index * 5)),
                MeasurementMetric::Valve,
                $valve,
            );
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    public function testTheBillingSectionShowsTheConsumptionOfTheRoom(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();
        $unit = $room->getUnit();
        $period = new BillingPeriod($unit, 'Abrechnung 2024/2025', new \DateTimeImmutable('2024-12-01'), new \DateTimeImmutable('2025-11-30'));
        $this->service(BillingPeriodRepository::class)->save($period);

        // Gerätewechsel: zwei Geräte, ein Raum, eine Periode.
        $this->reading($this->meter($unit, '11654649', $room), $period, '284');
        $this->reading($this->meter($unit, '21956341', $room), $period, '138');

        $text = $client->request('GET', '/raum/'.$room->getId().'/abrechnung')->text();

        self::assertStringContainsString('Abrechnung 2024/2025', $text);
        self::assertStringContainsString('422', $text);
        self::assertStringContainsString('über mehrere Geräte summiert', $text);
        // Umgerechnet wird nichts: Verbrauch und eigene Messung stehen nebeneinander.
        self::assertStringContainsString('nicht ineinander umgerechnet', $text);
    }

    public function testAnEstimateStaysVisibleInTheRoomDetail(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();
        $unit = $room->getUnit();
        $period = new BillingPeriod($unit, 'Abrechnung 2024/2025', new \DateTimeImmutable('2024-12-01'), new \DateTimeImmutable('2025-11-30'));
        $this->service(BillingPeriodRepository::class)->save($period);
        $reading = $this->reading($this->meter($unit, '11654649', $room), $period, '284');
        $reading->setEstimated(true);
        $this->service(MeterReadingRepository::class)->save($reading);

        $crawler = $client->request('GET', '/raum/'.$room->getId().'/abrechnung');

        self::assertGreaterThan(0, $crawler->filter('.badge--warn')->count());
    }

    public function testARoomWithDevicesButWithoutReadingsSaysSo(): void
    {
        $client = $this->signedIn();
        $room = $this->measuredRoom();
        $this->meter($room->getUnit(), '11654649', $room);

        $text = $client->request('GET', '/raum/'.$room->getId().'/abrechnung')->text();

        self::assertStringContainsString('11654649', $text);
        self::assertStringContainsString('noch keine Ablesung erfasst', $text);
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function meter(Unit $unit, string $number, Room $room): MeterDevice
    {
        $device = new MeterDevice($unit, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    public function testARoomOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->signedIn();
        $this->measuredRoom();
        $foreign = $this->createRoom($this->createUnit($this->createProperty('Zweites Haus'), 'Fremde Wohnung'), 'Fremdes Bad');

        // Die Seiten nehmen eine rohe Kennung aus der Adresse. Ein fremder Raum ist für sie nicht da.
        foreach (['', '/verlauf', '/abrechnung'] as $section) {
            $client->request('GET', '/raum/'.$foreign->getId().$section);

            self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode(), '/raum/{id}'.$section);
        }
    }

    private function measuredRoom(): Room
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
        $this->write($device, 'yesterday 08:00', [20.0, 20.5, 21.0]);

        return $room;
    }

    private function signedIn(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('raumdetail@example.org'));

        return $client;
    }
}
