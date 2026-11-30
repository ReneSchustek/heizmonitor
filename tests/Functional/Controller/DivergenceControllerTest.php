<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\DailyStatistic;
use App\Entity\HeatingInterval;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\DetectionStage;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\BillingPeriodRepository;
use App\Repository\HeatingIntervalRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\DetectedInterval;
use App\ValueObject\Quantity;
use App\ValueObject\StatisticValues;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Gegenüberstellung in der Oberfläche und im Bericht.
 *
 * Das Leitbeispiel steht auf der Seite: Der Verbrauch steigt von 313 auf 641,65, die
 * Heizaktivität um 8 Prozent. Daneben steht nichts, was aus beiden Zahlen eine dritte
 * machte. Der Bericht muss ohne die Anwendung lesbar sein, denn wer ihn in der Hand hält,
 * kennt das Programm nicht.
 */
final class DivergenceControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    /** @var list<BillingPeriod> */
    private array $periods = [];

    private Room $room;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('messvergleich-betrachter@example.org'));

        $client->request('GET', '/abrechnung/messvergleich');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/messvergleich');

        self::assertResponseIsSuccessful();
    }

    public function testAUnitWithoutPeriodsSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->createUnit($this->createProperty('Haus'), 'Wohnung');

        $text = $client->request('GET', '/abrechnung/messvergleich')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('keine Abrechnungsperiode erfasst', $text);
    }

    public function testTheExampleFromTheOriginalDescriptionIsOnThePage(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        $text = $client->request('GET', '/abrechnung/messvergleich/'.$this->latest()->getId())->text();

        self::assertResponseIsSuccessful();
        // Beide Reihen, jede mit eigener Einheit und eigener Veränderungsrate.
        self::assertStringContainsString('432 h', $text);
        self::assertStringContainsString('8 %', $text);
        self::assertStringContainsString('641,65', $text);
        self::assertStringContainsString('105 %', $text);
        // Der Abstand steht in Prozentpunkten.
        self::assertStringContainsString('97 Prozentpunkte', $text);
        self::assertStringContainsString('deutlich abweichend', $text);
    }

    public function testTheOverviewNamesTheRoomThatDeviates(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        $reasons = $client->request('GET', '/abrechnung/messvergleich')->filter('.reasons')->text();

        self::assertStringContainsString($this->room->getName(), $reasons);
        self::assertStringContainsString('97 Prozentpunkte', $reasons);
    }

    public function testTheVerdictNamesItsThreshold(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        $text = $client->request('GET', '/abrechnung/messvergleich/'.$this->latest()->getId())->text();

        self::assertMatchesRegularExpression('/auffällig ab \d+, deutlich abweichend ab \d+ Prozentpunkten/', $text);
    }

    public function testEveryFindingNamesTheHarmlessExplanations(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        $text = $client->request('GET', '/abrechnung/messvergleich/'.$this->latest()->getId())->text();

        foreach (['Schätzwert', 'Gerätewechsel', 'Verteilerschlüssel', 'Periodenlänge', 'Heizverhalten'] as $explanation) {
            self::assertStringContainsString($explanation, $text, $explanation);
        }
    }

    public function testNoFindingClaimsAnError(): void
    {
        // Der Bericht behauptet weder einen Messfehler noch eine falsche Abrechnung.
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        $text = $client->request('GET', '/abrechnung/messvergleich/'.$this->latest()->getId())->text();

        self::assertStringContainsString('behauptet weder einen Messfehler noch eine falsche Abrechnung', $text);
        self::assertStringNotContainsString('Messfehler festgestellt', $text);
    }

    public function testThePageNamesThatBothAreDifferentQuantities(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        $text = $client->request('GET', '/abrechnung/messvergleich/'.$this->latest()->getId())->text();

        self::assertStringContainsString('verschiedene Größen', $text);
        self::assertStringContainsString('nicht ineinander umgerechnet', $text);
    }

    public function testTooLittleCoverageShowsTheReasonInsteadOfAComparison(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], coverageDays: 100);

        $text = $client->request('GET', '/abrechnung/messvergleich/'.$this->latest()->getId())->text();

        self::assertStringContainsString('deckt weniger als 80 Prozent der Periode ab', $text);
        self::assertStringNotContainsString('Prozentpunkte', $text);
    }

    public function testAComparisonWithAnEstimateIsMarked(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], estimated: true);

        $crawler = $client->request('GET', '/abrechnung/messvergleich/'.$this->latest()->getId());

        self::assertGreaterThan(0, $crawler->filter('.badge--warn')->count());
        self::assertStringContainsString('geschätzt', $crawler->text());
    }

    public function testTheReportIsReadableWithoutTheApplication(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        $crawler = $client->request('GET', '/abrechnung/messvergleich/'.$this->latest()->getId().'/bericht');
        $text = $crawler->text();

        self::assertResponseIsSuccessful();
        // Das Verfahren steht in verständlichem Deutsch da.
        self::assertStringContainsString('Wie die Heizaktivität entsteht', $text);
        self::assertStringContainsString('Sie misst weder Wärme noch Energie', $text);
        // Beide Zeiträume und die Datengrundlage.
        self::assertStringContainsString('Abrechnung 2024/2025', $text);
        self::assertStringContainsString('Abrechnung 2023/2024', $text);
        self::assertStringContainsString('Abdeckung', $text);
        // Und ausdrücklich, dass es zwei Größen sind.
        self::assertStringContainsString('keinen Umrechnungsfaktor', $text);
        // Ohne die Bereichsnavigation der Anwendung.
        self::assertSame(0, $crawler->filter('.sidebar')->count());
    }

    public function testTheOverviewSummarisesTheLatestPeriod(): void
    {
        $client = $this->administratorClient();
        $this->prepare(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        $text = $client->request('GET', '/abrechnung/messvergleich')->text();

        self::assertStringContainsString('Abrechnung 2024/2025', $text);
        self::assertStringContainsString('1 Räume vergleichbar, davon 1 mit deutlicher Abweichung', $text);
    }

    public function testAPeriodOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $unit = $this->createUnit($this->createProperty('Zweites Haus'), 'Wohnung');
        $period = new BillingPeriod($unit, 'Abrechnung', new \DateTimeImmutable('2024-12-01'), new \DateTimeImmutable('2025-11-30'));
        $this->service(BillingPeriodRepository::class)->save($period);

        $client->request('GET', '/abrechnung/messvergleich/'.$period->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    /**
     * @param list<float>   $activityHours
     * @param list<?string> $consumption
     */
    private function prepare(array $activityHours, array $consumption, ?int $coverageDays = null, bool $estimated = false): void
    {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $this->room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->smartDevice($property);
        $meter = $this->meter($unit, '11654649');
        $this->periods = [];

        foreach ($activityHours as $index => $hours) {
            $period = $this->period($unit, $index);
            $this->periods[] = $period;
            $this->writeActivity($device, $period, $hours, $coverageDays);

            if (null !== ($consumption[$index] ?? null)) {
                $reading = new MeterReading($meter, $period, Quantity::of((string) $consumption[$index]));
                $reading->setEstimated($estimated && $index > 0);
                $this->service(MeterReadingRepository::class)->save($reading);
            }
        }

        $this->service(EntityManagerInterface::class)->flush();
    }

    private function writeActivity(SmartHomeDevice $device, BillingPeriod $period, float $hours, ?int $coverageDays): void
    {
        $days = $coverageDays ?? $period->days();
        $day = $period->getStartsOn();
        $manager = $this->service(EntityManagerInterface::class);

        for ($index = 0; $index < $days; ++$index) {
            // 288 Messpunkte sind ein voller Tag im Fünf-Minuten-Takt.
            $manager->persist(new DailyStatistic(
                $day->modify(\sprintf('+%d days', $index)),
                new StatisticValues(288, '21.00', '20.00', '22.00', '21.00', '21.00'),
                'v1',
                new \DateTimeImmutable('2026-09-04'),
                null,
                $this->room,
            ));
        }

        $start = $period->getStartsOn()->setTime(0, 0);
        $this->service(HeatingIntervalRepository::class)->saveAll([new HeatingInterval(
            $device,
            $this->room,
            new DetectedInterval(
                $start,
                $start->modify(\sprintf('+%d seconds', (int) round($hours * 3600))),
                DetectionStage::Valve,
                valveAverage: 60.0,
            ),
            'v1',
        )]);
    }

    private function meter(Unit $unit, string $number): MeterDevice
    {
        $device = new MeterDevice($unit, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($this->room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function smartDevice(Property $property): SmartHomeDevice
    {
        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $this->room, new \DateTimeImmutable('2020-01-01'));

        return $device;
    }

    private function period(Unit $unit, int $index): BillingPeriod
    {
        $start = (new \DateTimeImmutable('2023-12-01'))->modify(\sprintf('+%d years', $index));
        $period = new BillingPeriod(
            $unit,
            \sprintf('Abrechnung %d/%d', 2023 + $index, 2024 + $index),
            $start,
            $start->modify('+1 year')->modify('-1 day'),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function latest(): BillingPeriod
    {
        return $this->periods[\count($this->periods) - 1];
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('messvergleich-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
