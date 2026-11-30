<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\BillingField;
use App\Enum\CostKind;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Repository\BillingDocumentRepository;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Abrechnungsprüfung in der Oberfläche.
 *
 * Kein Befundtext behauptet eine Ursache. Die Prüfung rechnet nach; ob die Abrechnung
 * richtig oder rechtmäßig ist, sagt sie nicht — und der Bericht geht zum Abrechner.
 */
final class ReviewControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Unit $unitEntity;

    private BillingPeriod $period;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('nachrechnen-betrachter@example.org'));

        $client->request('GET', '/abrechnung/nachrechnen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/nachrechnen');

        self::assertResponseIsSuccessful();
    }

    public function testTheOverviewNamesTheHeaviestGrade(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $text = $client->request('GET', '/abrechnung/nachrechnen')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Prüfungen ausgeführt', $text);
    }

    public function testTheOverviewSaysWhyThePeriodIsMarked(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '612.40');
        $this->document([BillingField::TotalCosts->value => '1000.00']);

        $crawler = $client->request('GET', '/abrechnung/nachrechnen');

        self::assertStringContainsString('Summe der Einzelpositionen', $crawler->filter('.reasons')->text());
    }

    public function testAFalsifiedTotalIsFoundWithItsDifference(): void
    {
        // Die Posten ergeben 1.012,40 €, das Dokument weist 1.000,00 € aus.
        $client = $this->administratorClient();
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');
        $this->cost('Verbrauchskosten', CostKind::Consumption, '612.40');
        $this->document([BillingField::TotalCosts->value => '1000.00']);

        $text = $client->request('GET', '/abrechnung/nachrechnen/'.$this->period->getId())->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Summe der Einzelpositionen', $text);
        self::assertStringContainsString('1.012,40', $text);
        self::assertStringContainsString('12,40', $text);
        self::assertStringContainsString('abrechnung.pdf', $text);
    }

    public function testNoFindingTextClaimsACause(): void
    {
        // Ein Befund beschreibt, was rechnerisch nicht passt. Wer daraus eine Schuld liest,
        // legt sie hinein — die Anwendung tut es nicht.
        $client = $this->administratorClient();
        $this->prepare();
        $this->cost('Grundkosten', CostKind::Base, '400.00');

        $text = $client->request('GET', '/abrechnung/nachrechnen/'.$this->period->getId())->text();

        foreach (['falsch abgerechnet', 'Betrug', 'rechtswidrig', 'Fehler des Abrechners'] as $claim) {
            self::assertStringNotContainsString($claim, $text);
        }
    }

    public function testTheSummaryCountsEveryGrade(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $text = $client->request('GET', '/abrechnung/nachrechnen/'.$this->period->getId())->text();

        foreach (['unauffällig', 'Angabe', 'nicht prüfbar', 'auffällig', 'widersprüchlich'] as $grade) {
            self::assertStringContainsString($grade, $text);
        }
    }

    public function testThePrintableReportExplainsTheTerms(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $text = $client->request('GET', '/abrechnung/nachrechnen/'.$this->period->getId().'/bericht')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Prüfbericht zur Heizkostenabrechnung', $text);
        self::assertStringContainsString('Was die Begriffe bedeuten', $text);
        self::assertStringContainsString('Verteilerschlüssel', $text);
        self::assertStringContainsString('Verhältniszahl', $text);
    }

    public function testTheReportSaysThatItDoesNotJudge(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $text = $client->request('GET', '/abrechnung/nachrechnen/'.$this->period->getId().'/bericht')->text();

        self::assertStringContainsString('Sie beurteilt nicht', $text);
    }

    public function testAPeriodOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $foreign = $this->createUnit($this->createProperty('Zweites Haus'), 'Fremde Wohnung');
        $period = new BillingPeriod($foreign, 'Abrechnung', new \DateTimeImmutable('2024-12-01'), new \DateTimeImmutable('2025-11-30'));
        $this->service(BillingPeriodRepository::class)->save($period);

        $client->request('GET', '/abrechnung/nachrechnen/'.$period->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    /**
     * Ein übernommenes Dokument mit bestätigten Werten — die Grundlage der Fundstellen.
     *
     * @param array<string, string> $fields
     */
    private function document(array $fields): BillingDocument
    {
        $document = new BillingDocument(
            $this->unitEntity,
            'abrechnung.pdf',
            str_repeat('a', 64),
            1024,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );
        $document->setPeriod($this->period);

        $sequence = 0;

        foreach ($fields as $key => $raw) {
            $value = BillingDocumentValue::detected($document, BillingField::from($key), $sequence++, 1, $raw, $raw);
            $value->confirm();
            $document->addValue($value);
        }

        $this->service(BillingDocumentRepository::class)->save($document);

        return $document;
    }

    private function prepare(): void
    {
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $room = $this->createRoom($this->unitEntity, 'Wohnzimmer');
        $this->period = $this->createPeriod();
        $this->reading($this->device('HKV-1', $room), '643');
    }

    private function cost(string $name, CostKind $kind, string $amount): Cost
    {
        $category = new CostCategory($this->unitEntity->getProperty(), $name, $kind);
        $category->setDistributionKey('60/40');
        $this->service(CostCategoryRepository::class)->save($category);

        $cost = new Cost($this->period, $category, $name, Money::of($amount, 'EUR'));
        $this->service(CostRepository::class)->save($cost);

        return $cost;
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
        $client->loginUser($this->createUser('nachrechnen-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
