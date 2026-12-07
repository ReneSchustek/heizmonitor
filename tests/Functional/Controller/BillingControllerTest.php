<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\AuditLog;
use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Payment;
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
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Abrechnung in der Oberfläche.
 *
 * Geprüft wird vor allem, was nicht geht: eine zweite Periode über denselben Tag, ein
 * Kostenposten in einer abgeschlossenen Periode, das Löschen einer Periode mit Posten.
 *
 * Der Abschluss steht im Änderungsprotokoll. Eine Abrechnung, an der sich nach dem
 * Abschluss unbemerkt etwas ändern lässt, belegt nichts — und ein Abschluss, den niemand
 * nachvollziehen kann, auch nicht.
 */
final class BillingControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('abrechnung-betrachter@example.org'));

        $client->request('GET', '/abrechnung');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAnEmptyInstallationSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/abrechnung');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testAPeriodCanBeCreated(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();

        $crawler = $client->request('GET', '/abrechnung/neu/'.$unit->getId());
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form')->form(), [
            'billing_period[name]' => 'Abrechnung 2025/2026',
            'billing_period[startsOn]' => '2025-12-01',
            'billing_period[endsOn]' => '2026-11-30',
        ]);

        $periods = $this->periods()->findForUnit($unit);

        self::assertCount(1, $periods);
        self::assertSame('Abrechnung 2025/2026', $periods[0]->getName());
        // Beide Randtage gehören dazu — der 30. November ist der letzte Tag, nicht der
        // erste danach.
        self::assertSame('2026-11-30', $periods[0]->getEndsOn()->format('Y-m-d'));
        self::assertSame(365, $periods[0]->days());
    }

    public function testAnOverlappingPeriodIsRefusedWithAReason(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $this->period($unit, '2025-12-01', '2026-11-30');

        $crawler = $client->request('GET', '/abrechnung/neu/'.$unit->getId());
        $crawler = $client->submit($crawler->filter('form')->form(), [
            'billing_period[name]' => 'Zweite Abrechnung',
            'billing_period[startsOn]' => '2026-06-01',
            'billing_period[endsOn]' => '2027-05-31',
        ]);

        // Zwei Perioden über denselben Tag hießen, denselben Abschlag zweimal zu zählen.
        self::assertCount(1, $this->periods()->findForUnit($unit));
        self::assertStringContainsString('überschneidet sich', $crawler->filter('form')->text());
    }

    public function testACostIsRecordedWithItsCategory(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit, '2025-12-01', '2026-11-30');
        $category = $this->category($unit, 'Nahwärme Arbeitspreis', CostKind::Consumption);

        $crawler = $client->request('GET', '/abrechnung/'.$period->getId().'/kosten');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form[action$="/kosten"]')->form(), [
            'cost[name]' => 'Arbeitspreis Wärme',
            'cost[category]' => (string) $category->getId(),
            'cost[amount]' => '1234,56',
        ]);

        $costs = $this->service(CostRepository::class)->findForPeriod($period);

        self::assertCount(1, $costs);
        // Der Betrag steht auf den Cent, wie er eingetippt wurde.
        self::assertSame('1234.56', $costs[0]->getAmount()->amount);
        self::assertSame(CostKind::Consumption, $costs[0]->getKind());
    }

    public function testAnAmountThatIsNoNumberIsRefused(): void
    {
        $client = $this->administratorClient();
        $period = $this->period($this->unit(), '2025-12-01', '2026-11-30');
        $category = $this->category($period->getUnit(), 'Wartung', CostKind::Base);

        $crawler = $client->request('GET', '/abrechnung/'.$period->getId().'/kosten');
        $crawler = $client->submit($crawler->filter('form[action$="/kosten"]')->form(), [
            'cost[name]' => 'Wartung',
            'cost[category]' => (string) $category->getId(),
            'cost[amount]' => 'etwa hundert',
        ]);

        // Ein unlesbarer Betrag als 0,00 durchzulassen wäre die schlimmere Antwort.
        self::assertSame([], $this->service(CostRepository::class)->findForPeriod($period));
        self::assertStringContainsString('Betrag', $crawler->filter('form[action$="/kosten"]')->text());
    }

    public function testAClosedPeriodIsLockedAndTheCloseIsRecorded(): void
    {
        $client = $this->administratorClient();
        $period = $this->period($this->unit(), '2025-12-01', '2026-11-30');
        $category = $this->category($period->getUnit(), 'Wartung', CostKind::Base);

        $client->request('POST', '/abrechnung/'.$period->getId().'/abschluss', [
            '_token' => $this->token($client, $period, 'abschluss'),
        ]);
        self::assertResponseRedirects('/abrechnung/'.$period->getId());

        $client->request('POST', '/abrechnung/'.$period->getId().'/kosten', [
            'cost' => ['name' => 'Nachtrag', 'category' => (string) $category->getId(), 'amount' => '10,00'],
        ]);

        self::assertSame([], $this->service(CostRepository::class)->findForPeriod($period));
        self::assertTrue($this->reload($period)->isClosed());
        self::assertNotSame([], $this->entriesFor($period));
    }

    public function testAClosedPeriodCanBeReopenedDeliberately(): void
    {
        $client = $this->administratorClient();
        $period = $this->period($this->unit(), '2025-12-01', '2026-11-30');

        $client->request('POST', '/abrechnung/'.$period->getId().'/abschluss', [
            '_token' => $this->token($client, $period, 'abschluss'),
        ]);
        $client->request('POST', '/abrechnung/'.$period->getId().'/abschluss', [
            '_token' => $this->token($client, $period, 'abschluss'),
        ]);

        self::assertFalse($this->reload($period)->isClosed());
        // Beide Wechsel stehen im Protokoll: Wer die Sperre aufhebt, tut das nachvollziehbar.
        self::assertGreaterThanOrEqual(2, \count($this->entriesFor($period)));
    }

    public function testAPeriodWithCostsIsNotRemoved(): void
    {
        $client = $this->administratorClient();
        $period = $this->period($this->unit(), '2025-12-01', '2026-11-30');
        $category = $this->category($period->getUnit(), 'Wartung', CostKind::Base);
        $this->service(CostRepository::class)->save(new Cost($period, $category, 'Wartung', Money::of('80.00', 'EUR')));

        $client->request('POST', '/abrechnung/'.$period->getId().'/entfernen', [
            '_token' => $this->token($client, $period, 'entfernen'),
        ]);

        // Die Posten mitzunehmen wäre ein stiller Datenverlust.
        self::assertNotNull($this->periods()->find($period->getId()));
    }

    public function testAPeriodWithReadingsIsNotRemoved(): void
    {
        // Die Datenbank nähme die Ablesungen mit der Periode weg.
        $client = $this->administratorClient();
        $period = $this->period($this->unit(), '2025-12-01', '2026-11-30');
        $device = new MeterDevice($period->getUnit(), 'HKV-1', MeterKind::HeatCostAllocator);
        $this->service(MeterDeviceRepository::class)->save($device);
        $reading = new MeterReading($device, $period, Quantity::of('120', $device->getKind()->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        $client->request('POST', '/abrechnung/'.$period->getId().'/entfernen', [
            '_token' => $this->token($client, $period, 'entfernen'),
        ]);

        self::assertNotNull($this->periods()->find($period->getId()));
    }

    public function testTheOverviewShowsCostsAgainstInstalmentsAndNamesTheGap(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit, '2026-01-01', '2026-03-31');
        $category = $this->category($unit, 'Wartung', CostKind::Base);
        $this->service(CostRepository::class)->save(new Cost($period, $category, 'Wartung', Money::of('300.00', 'EUR')));

        // Nur zwei der drei Monate haben einen Abschlag.
        $payment = new Payment($unit, Money::of('100.00', 'EUR'), new \DateTimeImmutable('2026-01-01'));
        $payment->endAt(new \DateTimeImmutable('2026-02-28'));
        $this->service(PaymentRepository::class)->save($payment);

        $crawler = $client->request('GET', '/abrechnung/'.$period->getId());

        self::assertResponseIsSuccessful();
        $text = $crawler->filter('.detail-rows')->text();
        self::assertStringContainsString('300', $text);
        self::assertStringContainsString('200', $text);
        // Eine Summe, die aussieht wie ein Ergebnis, aber Monate auslässt, ist schlimmer als keine.
        self::assertStringContainsString('kein Abschlag hinterlegt', $crawler->filter('.badge--warn')->text());
    }

    public function testAPeriodOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Erstes Haus');
        $other = $this->createUnit($this->createProperty('Zweites Haus'), 'Fremde Wohnung');
        $period = $this->period($other, '2025-12-01', '2026-11-30');

        $client->request('GET', '/abrechnung');
        $client->request('GET', '/abrechnung/'.$period->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    /**
     * @return list<AuditLog>
     */
    private function entriesFor(BillingPeriod $period): array
    {
        /** @var list<AuditLog> $entries */
        $entries = $this->service(EntityManagerInterface::class)
            ->getRepository(AuditLog::class)
            ->findBy(['subjectType' => 'billing_period', 'subjectId' => (string) $period->getId()], ['id' => 'DESC']);

        return $entries;
    }

    /**
     * Holt die Periode frisch aus der Datenbank — der Kern wird zwischen zwei Anfragen neu
     * gestartet, und das Objekt aus dem Testcode weiß nichts von dem, was dazwischen lag.
     */
    private function reload(BillingPeriod $period): BillingPeriod
    {
        $fresh = $this->periods()->find($period->getId());

        if (null === $fresh) {
            throw new \LogicException('Die Abrechnungsperiode ist verschwunden.');
        }

        return $fresh;
    }

    /**
     * Die Marke von der Seite lesen, nicht selbst erzeugen: So ist mitgeprüft, dass die
     * Schaltfläche überhaupt dort steht.
     */
    private function token(KernelBrowser $client, BillingPeriod $period, string $action): string
    {
        $crawler = $client->request('GET', '/abrechnung/'.$period->getId());
        $path = '/abrechnung/'.$period->getId().'/'.$action;

        return (string) $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');
    }

    private function period(Unit $unit, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod(
            $unit,
            'Abrechnung '.$from,
            new \DateTimeImmutable($from),
            new \DateTimeImmutable($until),
        );

        $this->periods()->save($period);

        return $period;
    }

    private function category(Unit $unit, string $name, CostKind $kind): CostCategory
    {
        $category = new CostCategory($unit->getProperty(), $name, $kind);
        $this->service(CostCategoryRepository::class)->save($category);

        return $category;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function periods(): BillingPeriodRepository
    {
        return $this->service(BillingPeriodRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('abrechnung-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
