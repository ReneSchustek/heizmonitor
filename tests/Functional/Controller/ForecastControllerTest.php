<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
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
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Hochrechnung in der Oberfläche und im Export.
 *
 * Die Kennzeichnung ist hier der Prüfgegenstand, nicht die Zahl. Sie gehört an jede einzelne
 * Stelle, auch in die Tabelle, wo keine Fußzeile mitreist. Wer eine Zeile in ein Schreiben
 * an den Abrechner kopiert, muss ihr ansehen, dass sie eine Prognose ist.
 */
final class ForecastControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('hochrechnung-betrachter@example.org'));

        $client->request('GET', '/abrechnung/hochrechnung');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/hochrechnung');

        self::assertResponseIsSuccessful();
    }

    public function testWithoutAnyBasisThePageSaysSoInsteadOfShowingANumber(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $this->createRoom($unit, 'Wohnzimmer');
        $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');

        $text = $client->request('GET', '/abrechnung/hochrechnung')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('keine Grundlage', $text);
    }

    public function testTheSpanIsTheHeadlineAndCarriesTheMarker(): void
    {
        $client = $this->administratorClient();
        $period = $this->runningPeriodWithHistory();

        $crawler = $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId());

        self::assertResponseIsSuccessful();
        // Die Spannweite steht groß, die Kennzeichnung unmittelbar daneben.
        self::assertStringContainsString('bis', $crawler->filter('.forecast-headline')->first()->text());
        self::assertStringContainsString('Prognose', $crawler->filter('.forecast-headline .badge')->first()->text());
    }

    public function testEveryForecastValueOnThePageStandsBesideItsMarker(): void
    {
        $client = $this->administratorClient();
        $period = $this->runningPeriodWithHistory();

        $crawler = $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId());
        $rows = $crawler->filter('.forecast-block tbody tr');

        self::assertGreaterThan(0, $rows->count());

        foreach ($rows as $row) {
            self::assertStringContainsString('Prognose', (string) $row->textContent);
        }
    }

    public function testTheMethodsStandSideBySideWithTheirBasis(): void
    {
        $client = $this->administratorClient();
        $period = $this->runningPeriodWithHistory();

        $text = $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId())->text();

        self::assertStringContainsString('Bisheriger Verlauf', $text);
        self::assertStringContainsString('Wie die Vorperiode', $text);
        self::assertStringContainsString('Tagesmittel der Vorperioden', $text);
        // Die witterungsabhängigen Verfahren nennen ihren Grund, statt zu raten.
        self::assertStringContainsString('keine Wetterquelle eingerichtet', $text);
        self::assertStringContainsString('Stützpunkt', $text);
    }

    public function testEveryRowOfTheTableCarriesTheMarkerAsItsOwnColumn(): void
    {
        $client = $this->administratorClient();
        $period = $this->runningPeriodWithHistory();

        $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId().'/tabelle');
        $rows = $this->csvRows($client);

        self::assertSame('Art des Werts', $rows[0][4]);
        self::assertGreaterThan(1, \count($rows));

        foreach (\array_slice($rows, 1) as $row) {
            self::assertSame('Prognose', $row[4], implode(';', $row));
        }
    }

    public function testTheCostForecastNeedsACompleteCostStructure(): void
    {
        $client = $this->administratorClient();
        $period = $this->runningPeriodWithHistory();

        $text = $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId())->text();

        self::assertStringContainsString('keine Kosten erfasst', $text);
    }

    public function testACompleteCostStructureCarriesIntoTheCostForecast(): void
    {
        $client = $this->administratorClient();
        $period = $this->runningPeriodWithHistory();
        $previous = $this->service(BillingPeriodRepository::class)->findBefore($period);
        self::assertInstanceOf(BillingPeriod::class, $previous);
        $this->cost($previous, 'Grundkosten', CostKind::Base, '400.00');
        $this->cost($previous, 'Verbrauchskosten', CostKind::Consumption, '600.00');

        $text = $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId())->text();

        self::assertStringContainsString('Voraussichtliche Kosten', $text);
        self::assertStringNotContainsString('keine Kosten erfasst', $text);
    }

    public function testAnUnclassifiedPositionStopsTheCostForecast(): void
    {
        $client = $this->administratorClient();
        $period = $this->runningPeriodWithHistory();
        $previous = $this->service(BillingPeriodRepository::class)->findBefore($period);
        self::assertInstanceOf(BillingPeriod::class, $previous);
        $this->cost($previous, 'Grundkosten', CostKind::Base, '400.00');
        $this->cost($previous, 'Verbrauchskosten', CostKind::Consumption, '600.00');
        $this->cost($previous, 'Sonstiges', CostKind::Other, '25.00');

        $text = $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId())->text();

        self::assertStringContainsString('weder als Grundkosten noch als Verbrauchskosten', $text);
    }

    public function testWithoutRecordsTheReviewSaysSoInsteadOfRanking(): void
    {
        $client = $this->administratorClient();
        $period = $this->runningPeriodWithHistory();

        $text = $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId())->text();

        self::assertStringContainsString('Welches Verfahren bisher am nächsten lag', $text);
        self::assertStringContainsString('noch keine abgeschlossene Periode', $text);
    }

    public function testAPeriodOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $foreign = $this->createUnit($this->createProperty('Zweites Haus'), 'Fremde Wohnung');
        $period = $this->period($foreign, '2024/25', '2024-12-01', '2025-11-30');

        $client->request('GET', '/abrechnung/hochrechnung/'.$period->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    /**
     * Eine laufende Periode mit Zwischenstand und einer abgeschlossenen Vorperiode — die
     * Lage, in der drei Verfahren rechnen und zwei ihren Grund nennen.
     */
    private function runningPeriodWithHistory(): BillingPeriod
    {
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);

        $closed = $this->period($unit, '2023', '2023-01-01', '2023-12-31');
        $this->reading($device, $closed, '730');

        $running = $this->period($unit, '2024', '2024-01-01', '2024-04-09');
        $this->reading($device, $running, '500', '2024-02-19');

        return $running;
    }

    /**
     * @return list<list<string>>
     */
    private function csvRows(KernelBrowser $client): array
    {
        $rows = [];

        foreach (explode("\n", trim($this->body($client))) as $line) {
            $fields = str_getcsv(trim($line, "\r\u{FEFF}"), ';', '"', '');
            $rows[] = array_map(static fn (?string $field): string => $field ?? '', $fields);
        }

        return $rows;
    }

    /**
     * Der Rumpf der Antwort.
     *
     * Über die Antwort des Browsers und nicht über die des Kerns: Eine `StreamedResponse`
     * gibt ihren Inhalt genau einmal heraus, und der Browser hat ihn schon aufgefangen.
     */
    private function body(KernelBrowser $client): string
    {
        return $client->getInternalResponse()->getContent();
    }

    private function cost(BillingPeriod $period, string $name, CostKind $kind, string $amount): Cost
    {
        $category = new CostCategory($period->getProperty(), $name, $kind);
        $category->setDistributionKey('70/30');
        $this->service(CostCategoryRepository::class)->save($category);

        $cost = new Cost($period, $category, $name, Money::of($amount, 'EUR'));
        $this->service(CostRepository::class)->save($cost);

        return $cost;
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption, ?string $recordedOn = null): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $reading->setRecordedOn(null === $recordedOn ? null : new \DateTimeImmutable($recordedOn));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function device(Unit $unit, string $number, ?Room $room = null): MeterDevice
    {
        $device = new MeterDevice($unit, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function period(Unit $unit, string $name, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($unit, 'Abrechnung '.$name, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('hochrechnung-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
