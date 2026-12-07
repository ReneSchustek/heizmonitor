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
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Summen der Liegenschaft und der eigene Anteil daran.
 *
 * Ausschließlich Summen. Das Formular hat kein Feld für Namen, Wohnungskennungen oder
 * Einzelverbräuche fremder Parteien — und auch keines für Bemerkungen, denn das wäre die
 * Stelle, an der sie doch landeten.
 */
final class PropertyBillingControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Unit $unitEntity;

    private BillingPeriod $period;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('liegenschaft-betrachter@example.org'));

        $client->request('GET', '/abrechnung/liegenschaft');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/liegenschaft');

        self::assertResponseIsSuccessful();
    }

    public function testWithoutTotalsThePageExplainsWhatToEnter(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $text = $client->request('GET', '/abrechnung/liegenschaft')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Keine Summen der Liegenschaft erfasst', $text);
        self::assertStringContainsString('ausschließlich Summen', $text);
    }

    public function testTheOwnShareIsShownOverThePeriods(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->totals('4200.00', '800.00', '12500');

        $text = $client->request('GET', '/abrechnung/liegenschaft')->text();

        // Eigene Kosten 1.000 € von 5.000 € sind 20 %, 2.500 von 12.500 Einheiten ebenso.
        self::assertStringContainsString('20,0 %', $text);
        self::assertStringContainsString('4.200,00', $text);
        self::assertStringContainsString('12.500', $text);
    }

    public function testWithoutOwnReadingsThereIsNoConsumptionShare(): void
    {
        $client = $this->administratorClient();
        $this->prepare(withReading: false);
        $this->totals('4200.00', '800.00', '12500');

        $text = $client->request('GET', '/abrechnung/liegenschaft')->text();

        self::assertStringContainsString('gibt es keinen Anteil', $text);
    }

    public function testTheFormOffersNoFieldForPersonalData(): void
    {
        // Drei Felder und kein Freitext: Angaben zu fremden Parteien dürfen hier nicht landen.
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/abrechnung/liegenschaft/'.$this->period->getId());
        $names = $crawler->filter('form input, form textarea, form select')->each(
            static fn ($node): string => (string) $node->attr('name'),
        );

        self::assertResponseIsSuccessful();
        self::assertSame(0, $crawler->filter('form textarea')->count());

        foreach ($names as $name) {
            self::assertSame(0, preg_match('/name|mieter|tenant|wohnung|apartment|bemerkung|note/i', $name), $name);
        }
    }

    public function testTheTotalsCanBeEnteredAndRemoved(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $client->request('GET', '/abrechnung/liegenschaft/'.$this->period->getId());
        $client->submitForm('Speichern', [
            'property_billing[heatingCosts]' => '4200,00',
            'property_billing[waterCosts]' => '800,00',
            'property_billing[totalUnits]' => '12500',
        ]);

        self::assertResponseRedirects('/abrechnung/liegenschaft');
        $saved = $this->service(PropertyBillingRepository::class)->findForPeriod($this->period);
        self::assertInstanceOf(PropertyBilling::class, $saved);
        self::assertSame('4200.00', $saved->getHeatingCosts()->amount);
        self::assertSame('12500.000', $saved->getTotalUnits()->amount);
    }

    public function testTheTotalsCanBeRemovedAgain(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->totals('4200.00', '800.00', '12500');

        $client->request('GET', '/abrechnung/liegenschaft/'.$this->period->getId());
        $client->submitForm('Entfernen');

        self::assertResponseRedirects('/abrechnung/liegenschaft');
        self::assertNull($this->service(PropertyBillingRepository::class)->findForPeriod($this->period));
    }

    public function testTheTotalsOfAClosedPeriodAreLocked(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->period->close(new \DateTimeImmutable('2025-12-15'));
        $this->service(BillingPeriodRepository::class)->save($this->period);

        $client->request('GET', '/abrechnung/liegenschaft/'.$this->period->getId());

        self::assertResponseRedirects('/abrechnung/liegenschaft');
    }

    public function testAnIncompleteFormCreatesNoHalfRecord(): void
    {
        // Ein halber Datensatz verdeckte nur die Meldung am Feld.
        $client = $this->administratorClient();
        $this->prepare();

        $client->request('GET', '/abrechnung/liegenschaft/'.$this->period->getId());
        $client->submitForm('Speichern', [
            'property_billing[heatingCosts]' => '',
            'property_billing[waterCosts]' => '800,00',
            'property_billing[totalUnits]' => '12500',
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertNull($this->service(PropertyBillingRepository::class)->findForPeriod($this->period));
    }

    public function testAPeriodOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $foreign = $this->createUnit($this->createProperty('Zweites Haus'), 'Fremde Wohnung');
        $period = new BillingPeriod($foreign, 'Abrechnung', new \DateTimeImmutable('2024-12-01'), new \DateTimeImmutable('2025-11-30'));
        $this->service(BillingPeriodRepository::class)->save($period);

        $client->request('GET', '/abrechnung/liegenschaft/'.$period->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    /**
     * Eine Wohnung mit 1.000 € eigenen Kosten und 2.500 eigenen Verbrauchseinheiten.
     */
    private function prepare(bool $withReading = true): void
    {
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $room = $this->createRoom($this->unitEntity, 'Wohnzimmer');
        $this->period = $this->createPeriod();
        $this->cost('Verbrauchskosten', CostKind::Consumption, '1000.00');

        if ($withReading) {
            $this->reading($this->device('HKV-1', $room), '2500');
        }
    }

    private function totals(string $heating, string $water, string $units): PropertyBilling
    {
        $totals = new PropertyBilling(
            $this->period,
            Money::of($heating, 'EUR'),
            Money::of($water, 'EUR'),
            Quantity::of($units),
        );
        $this->service(PropertyBillingRepository::class)->save($totals);

        return $totals;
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
        $client->loginUser($this->createUser('liegenschaft-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
