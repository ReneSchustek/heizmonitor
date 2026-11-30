<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Repository\BillingPeriodRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Wasserseite.
 *
 * Wasser taucht in keiner Wärmekennzahl auf und keine Wärmekennzahl hier. Es hat eine
 * eigene Einheit, einen eigenen Preis und eine eigene Abrechnung.
 */
final class WaterControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Unit $unitEntity;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('wasser-betrachter@example.org'));

        $client->request('GET', '/abrechnung/wasser');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/wasser');

        self::assertResponseIsSuccessful();
    }

    public function testWithoutAWaterMeterThePageExplainsInsteadOfShowingZero(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $text = $client->request('GET', '/abrechnung/wasser')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Kein Wasserzähler erfasst', $text);
        self::assertStringNotContainsString('0,000', $text);
    }

    public function testWarmAndColdAreShownAsSeparateSeries(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device('W-1', MeterKind::HotWaterMeter), $period, '18.500');
        $this->reading($this->device('K-1', MeterKind::ColdWaterMeter), $period, '42.300');

        $crawler = $client->request('GET', '/abrechnung/wasser');
        $text = $crawler->text();

        self::assertSame(2, $crawler->filter('.water-block')->count());
        self::assertStringContainsString('18,5', $text);
        self::assertStringContainsString('42,3', $text);
        self::assertStringContainsString('Mittel je Tag', $text);
    }

    public function testTheHeatingConsumptionDoesNotAppearOnThisPage(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device('HKV-1', MeterKind::HeatCostAllocator), $period, '643');

        $text = $client->request('GET', '/abrechnung/wasser')->text();

        self::assertStringNotContainsString('643', $text);
        self::assertStringContainsString('Kein Wasserzähler erfasst', $text);
    }

    public function testWithoutAPreviousPeriodThereIsNoChange(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device('K-1', MeterKind::ColdWaterMeter), $period, '42.300');

        $text = $client->request('GET', '/abrechnung/wasser')->text();

        self::assertStringContainsString('keine frühere Periode mit Ablesung', $text);
    }

    public function testADecliningMeterIsQuestionedAndNotRefused(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $period = $this->period('2024/25', '2024-12-01', '2025-11-30');
        $reading = $this->reading($this->device('K-1', MeterKind::ColdWaterMeter), $period, '42.300');
        $reading->setStartValue(Quantity::of('1200', 'm³'));
        $reading->setEndValue(Quantity::of('42.300', 'm³'));
        $this->service(MeterReadingRepository::class)->save($reading);

        $text = $client->request('GET', '/abrechnung/wasser')->text();

        self::assertStringContainsString('Stand rückläufig', $text);
        self::assertStringContainsString('meist ein', $text);
        // Der Wert steht trotzdem da — hinterfragt heißt nicht abgewiesen.
        self::assertStringContainsString('42,3', $text);
    }

    private function prepare(): void
    {
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->createRoom($this->unitEntity, 'Bad');
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function device(string $number, MeterKind $kind): MeterDevice
    {
        $device = new MeterDevice($this->unitEntity, $number, $kind);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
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
        $client->loginUser($this->createUser('wasser-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
