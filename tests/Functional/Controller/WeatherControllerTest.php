<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Entity\WeatherMeasurement;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Repository\BillingPeriodRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\PropertyRepository;
use App\Repository\WeatherMeasurementRepository;
use App\Service\DegreeDays;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Wetterseite.
 *
 * Wetter ist optional. Ohne Ort und ohne Daten steht dort der Weg zur Einrichtung und
 * keine Zahl — kein Ersatzwert, keine Vorgabe-Außentemperatur und keine Herleitung aus
 * Innentemperaturen.
 *
 * Verfahren und Grenzwerte stehen an jeder Auswertung. Zwei Zahlen aus verschiedenen
 * Heizgrenzen sind nicht vergleichbar.
 */
final class WeatherControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Property $property;

    private Unit $unitEntity;

    private Room $room;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('wetter-betrachter@example.org'));

        $client->request('GET', '/wetter');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/wetter');

        self::assertResponseIsSuccessful();
    }

    public function testWithoutALocationThePageShowsTheWayThere(): void
    {
        $client = $this->administratorClient();
        $this->prepare(withLocation: false);

        $text = $client->request('GET', '/wetter')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Kein Ort hinterlegt', $text);
        self::assertStringContainsString('persönliches Datum', $text);
        self::assertStringContainsString('Ort am Objekt eintragen', $text);
    }

    public function testWithALocationButNoDataItSaysSoInsteadOfShowingZero(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $text = $client->request('GET', '/wetter')->text();

        self::assertStringContainsString('Noch keine Wetterdaten', $text);
        self::assertStringNotContainsString('0,0 Kd', $text);
    }

    public function testTheRecentDaysAreDrawnAndSummed(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        // Bis einschließlich heute: Der Verlauf zeigt die zurückliegenden Tage, und ein
        // Tag in der Zukunft gehört nicht dazu.
        $this->days('2026-08-16', 20, 4.0);

        $crawler = $client->request('GET', '/wetter');
        $text = $crawler->text();

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('svg.chart polyline.chart__line')->count());
        // Zwanzig Tage zu vier Grad: je Tag sechzehn Kelvintage, zusammen 320.
        self::assertStringContainsString('320,0 Kd', $text);
        self::assertStringContainsString('Attrappe', $text);
    }

    public function testTheMethodAndItsLimitsStandBesideEveryNumber(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->days('2026-08-31', 5, 4.0);

        $text = $client->request('GET', '/wetter')->text();

        self::assertStringContainsString('VDI 2067', $text);
        self::assertStringContainsString('Heizgrenze von 15,0', $text);
        self::assertStringContainsString('Raumbezugstemperatur von 20,0', $text);
    }

    public function testTheConsumptionPerDegreeDayIsShownPerRoom(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2026-01-01', '2026-01-10');
        $this->reading($period, '160');
        $this->days('2026-01-01', 10, 4.0);

        $text = $client->request('GET', '/wetter')->text();

        // Zehn Tage zu vier Grad sind 160 Kelvintage; 160 Einheiten darauf sind genau eine.
        self::assertStringContainsString('Wohnzimmer', $text);
        self::assertStringContainsString('1', $text);
        self::assertStringContainsString('Verbrauch je Heizgradtag', $text);
    }

    public function testAnIncompleteSeriesGivesNoRatio(): void
    {
        // Heizgradtage aus der Hälfte der Tage sähen aus wie eine Periodensumme.
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2026-01-01', '2026-01-10');
        $this->reading($period, '160');
        $this->days('2026-01-01', 5, 4.0);

        $text = $client->request('GET', '/wetter')->text();

        self::assertStringContainsString('nur 50 % der Tage', $text);
        self::assertStringContainsString('vollständige Wetterreihe', $text);
    }

    public function testAUnitWithoutPeriodsSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->days('2026-08-31', 5, 4.0);

        $text = $client->request('GET', '/wetter')->text();

        self::assertStringContainsString('keine Abrechnungsperiode erfasst', $text);
    }

    private function prepare(bool $withLocation = true): void
    {
        $this->property = $this->createProperty('Haus');

        if ($withLocation) {
            $this->property->setLatitude('52.520000');
            $this->property->setLongitude('13.405000');
            $this->service(PropertyRepository::class)->save($this->property);
        }

        $this->unitEntity = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($this->unitEntity, 'Wohnzimmer');
    }

    /**
     * Eine Reihe gleich kalter Tage — damit die Summe im Kopf nachzurechnen ist.
     */
    private function days(string $from, int $count, float $mean): void
    {
        $day = new \DateTimeImmutable($from);
        $written = [];

        for ($index = 0; $index < $count; ++$index) {
            $measurement = new WeatherMeasurement(
                $this->property,
                $day,
                $mean,
                $mean - 3.0,
                $mean + 3.0,
                'Attrappe Wetter',
                new \DateTimeImmutable('2026-09-04 02:00:00'),
            );
            $measurement->setDegreeDays(DegreeDays::of($mean, 15.0, 20.0), 15.0, 20.0);
            $written[] = $measurement;
            $day = $day->modify('+1 day');
        }

        $this->service(WeatherMeasurementRepository::class)->saveAll($written);
    }

    private function reading(BillingPeriod $period, string $consumption): MeterReading
    {
        $device = new MeterDevice($this->unitEntity, 'HKV-1', MeterKind::HeatCostAllocator);
        $device->setRoom($this->room);
        $this->service(MeterDeviceRepository::class)->save($device);

        $reading = new MeterReading($device, $period, Quantity::of($consumption));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function period(string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($this->unitEntity, 'Abrechnung 2026', new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('wetter-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
