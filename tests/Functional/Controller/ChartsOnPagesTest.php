<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\PropertyBilling;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\CostKind;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\PropertyBillingRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Die Auswertungen zeigen ihre Zahlen auch als Bild.
 *
 * Ein Diagramm ordnet ein, es ersetzt nichts. Neben jedem Bild steht die Tabelle mit den
 * Zahlen — eine Sprachausgabe liest kein SVG, und wer eine Zahl abschreiben will, braucht
 * sie als Zahl.
 *
 * Die Diagramme tragen keinen Stil am Element. Ein Balken mit eigener Farbe entzöge sich der
 * Gestaltungslinie; `DesignLineTest` prüft die Vorlagen auf fest verdrahtete Farben.
 */
final class ChartsOnPagesTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Unit $unitEntity;

    private Room $room;

    public function testTheCostTrendIsDrawnAndListed(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2023', '2023-01-01', '2023-12-31');
        $this->cost($period, '1000.00');
        $this->reading($period, '1000');

        $crawler = $client->request('GET', '/abrechnung/kostenverlauf');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('svg.chart rect.chart__bar')->count());
        self::assertGreaterThan(0, $crawler->filter('table tbody tr')->count());
        self::assertGreaterThan(0, $crawler->filter('.chart-legend li')->count());
    }

    public function testTheWaterSeriesIsDrawn(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2023', '2023-01-01', '2023-12-31');
        $this->reading($period, '42.300', MeterKind::ColdWaterMeter);

        $crawler = $client->request('GET', '/abrechnung/wasser');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('svg.chart rect.chart__bar')->count());
    }

    public function testThePropertyShareIsDrawnAsALine(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $first = $this->period('2023', '2023-01-01', '2023-12-31');
        $second = $this->period('2024', '2024-01-01', '2024-12-31');
        $this->reading($first, '2500');
        $this->reading($second, '2600');
        $this->totals($first, '12500');
        $this->totals($second, '12500');

        $crawler = $client->request('GET', '/abrechnung/liegenschaft');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('svg.chart polyline.chart__line')->count());
        self::assertGreaterThan(0, $crawler->filter('svg.chart line.chart__dot')->count());
    }

    public function testTheReviewSummaryIsDrawn(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2023', '2023-01-01', '2023-12-31');

        $crawler = $client->request('GET', '/abrechnung/nachrechnen/'.$period->getId());

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('svg.chart rect.chart__bar')->count());
    }

    public function testTheForecastMethodsAreDrawn(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $closed = $this->period('2023', '2023-01-01', '2023-12-31');
        $this->reading($closed, '730');
        $running = $this->period('2024', '2024-01-01', '2024-04-09');
        $this->reading($running, '500', MeterKind::HeatCostAllocator, '2024-02-19');

        $crawler = $client->request('GET', '/abrechnung/hochrechnung/'.$running->getId());

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('svg.chart rect.chart__bar')->count());
    }

    public function testNoChartCarriesAStyleAttribute(): void
    {
        // Ein Stil am Element entzöge sich der Gestaltungslinie und stünde im dunklen
        // Erscheinungsbild falsch.
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2023', '2023-01-01', '2023-12-31');
        $this->cost($period, '1000.00');
        $this->reading($period, '1000');

        $crawler = $client->request('GET', '/abrechnung/kostenverlauf');

        self::assertSame(0, $crawler->filter('svg [style]')->count());
    }

    private function prepare(): void
    {
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->room = $this->createRoom($this->unitEntity, 'Wohnzimmer');
    }

    private function totals(BillingPeriod $period, string $units): PropertyBilling
    {
        $totals = new PropertyBilling($period, Money::of('4200.00', 'EUR'), Money::of('800.00', 'EUR'), Quantity::of($units));
        $this->service(PropertyBillingRepository::class)->save($totals);

        return $totals;
    }

    private function cost(BillingPeriod $period, string $amount): Cost
    {
        $category = new CostCategory($this->unitEntity->getProperty(), 'Verbrauchskosten', CostKind::Consumption);
        $category->setDistributionKey('60/40');
        $this->service(CostCategoryRepository::class)->save($category);

        $cost = new Cost($period, $category, 'Verbrauchskosten', Money::of($amount, 'EUR'));
        $this->service(CostRepository::class)->save($cost);

        return $cost;
    }

    private function reading(
        BillingPeriod $period,
        string $consumption,
        MeterKind $kind = MeterKind::HeatCostAllocator,
        ?string $recordedOn = null,
    ): MeterReading {
        $device = new MeterDevice($this->unitEntity, $kind->value.'-'.$period->getName(), $kind);
        $device->setRoom($this->room);
        $this->service(MeterDeviceRepository::class)->save($device);

        $reading = new MeterReading($device, $period, Quantity::of($consumption, $kind->unit()));
        $reading->setRecordedOn(null === $recordedOn ? null : new \DateTimeImmutable($recordedOn));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function period(string $name, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($this->unitEntity, 'Abrechnung '.$name, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('diagramm-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
