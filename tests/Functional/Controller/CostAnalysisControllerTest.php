<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Payment;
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
use App\Repository\PaymentRepository;
use App\Repository\RoomRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Kostenseite in der Oberfläche.
 *
 * Der Saldo bekommt ein Wort und nicht nur ein Vorzeichen, und die Aufteilung auf die
 * Räume entsteht nur bei vollständigen Angaben — sonst steht dort, welche fehlt.
 */
final class CostAnalysisControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Unit $unitEntity;

    private BillingPeriod $period;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('kosten-betrachter@example.org'));

        $client->request('GET', '/abrechnung/kostenverlauf');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/kostenverlauf');

        self::assertResponseIsSuccessful();
    }

    public function testTheTrendShowsThePricePerUnit(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->cost('Verbrauchskosten', CostKind::Consumption, '1000.00');

        $text = $client->request('GET', '/abrechnung/kostenverlauf')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Preis je Verbrauchseinheit', $text);
        // 1.000,00 € auf 1.000 Einheiten sind ein Euro je Einheit.
        self::assertStringContainsString('1,00', $text);
    }

    public function testWithoutReadingsThePriceIsMissingAndSaysWhy(): void
    {
        $client = $this->administratorClient();
        $this->prepare(withReadings: false);
        $this->cost('Verbrauchskosten', CostKind::Consumption, '1000.00');

        $text = $client->request('GET', '/abrechnung/kostenverlauf')->text();

        self::assertStringContainsString('keinen Preis je Einheit', $text);
    }

    public function testTheBalanceCarriesAWordAndNotOnlyASign(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->cost('Verbrauchskosten', CostKind::Consumption, '1000.00');
        $this->payment('50.00');

        $text = $client->request('GET', '/abrechnung/'.$this->period->getId().'/kosten')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Nachzahlung', $text);
    }

    public function testTheDistributionNamesTheMissingRoomArea(): void
    {
        $client = $this->administratorClient();
        $this->prepare(withAreas: false);
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $text = $client->request('GET', '/abrechnung/'.$this->period->getId().'/kosten')->text();

        self::assertStringContainsString('fehlt die Wohnfläche', $text);
        self::assertStringContainsString('Wohnzimmer', $text);
    }

    public function testACompleteStructureShowsTheCalculationBesideTheAmounts(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $text = $client->request('GET', '/abrechnung/'.$this->period->getId().'/kosten')->text();

        self::assertStringContainsString('Aufteilung auf die Räume', $text);
        self::assertStringContainsString('nach Verbrauchseinheiten', $text);
        self::assertStringContainsString('nach Wohnfläche', $text);
        self::assertStringContainsString('50,00', $text);
    }

    public function testTheSharesAreShownAsBarsAndNotAsACircle(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '600.00');

        $crawler = $client->request('GET', '/abrechnung/'.$this->period->getId().'/kosten');

        self::assertSame(2, $crawler->filter('.chart--bar')->count());
    }

    /**
     * Ein Raum mit 1.000 Einheiten und 50 Quadratmetern.
     */
    private function prepare(bool $withReadings = true, bool $withAreas = true): void
    {
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $room = $this->createRoom($this->unitEntity, 'Wohnzimmer');

        if ($withAreas) {
            $room->setArea('50.00');
            $this->service(RoomRepository::class)->save($room);
        }

        $this->period = $this->createPeriod();

        if ($withReadings) {
            $this->reading($this->device('HKV-1', $room), '1000');
        }
    }

    private function cost(string $name, CostKind $kind, string $amount): Cost
    {
        $category = new CostCategory($this->unitEntity->getProperty(), $name, $kind);
        $category->setDistributionKey('70/30');
        $this->service(CostCategoryRepository::class)->save($category);

        $cost = new Cost($this->period, $category, $name, Money::of($amount, 'EUR'));
        $this->service(CostRepository::class)->save($cost);

        return $cost;
    }

    private function payment(string $amount): Payment
    {
        $payment = new Payment($this->unitEntity, Money::of($amount, 'EUR'), new \DateTimeImmutable('2024-12-01'));
        $this->service(PaymentRepository::class)->save($payment);

        return $payment;
    }

    private function reading(MeterDevice $device, string $consumption): MeterReading
    {
        $reading = new MeterReading($device, $this->period, Quantity::of($consumption, $device->getKind()->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function device(string $number, Room $room): MeterDevice
    {
        $device = new MeterDevice($this->unitEntity, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function createPeriod(): BillingPeriod
    {
        $period = new BillingPeriod(
            $this->unitEntity,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('kosten-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
