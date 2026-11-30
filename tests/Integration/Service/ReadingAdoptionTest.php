<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\Unit;
use App\Enum\BillingField;
use App\Enum\MeterKind;
use App\Enum\ValueOrigin;
use App\Repository\BillingPeriodRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Service\BillingDocumentAdoption;
use App\Service\BillingDocumentReview;
use App\Service\BillingImportService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\SampleBilling;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Aus einer geprüften Abrechnung werden Erfassungsgeräte und Ablesungen.
 *
 * Kein Raum wird zugeordnet. Die Abrechnung nennt einen Raumnamen, und der landet als
 * Bezeichnung am Gerät. Welcher Raum der Anwendung gemeint ist, entscheidet der Benutzer.
 *
 * Nichts wird überschrieben. Ein bekanntes Gerät bekommt eine Ablesung dazu und keine
 * neuen Stammdaten; eine vorhandene Ablesung bleibt stehen und der Fall wird gemeldet.
 */
final class ReadingAdoptionTest extends KernelTestCase
{
    use CreatesStructure;

    protected function tearDown(): void
    {
        SampleBilling::purge($this->archive());
        parent::tearDown();
    }

    public function testTheDevicesAndReadingsOfTheBillArise(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);
        $document = $this->reviewed($unit, $period);

        $report = $this->adoption()->adopt($document, null);

        // Der Jahrgang führt zwei Erfassungsgeräte, beide mit Verbrauchsangabe.
        self::assertSame(2, $report->devicesCreated);
        self::assertSame(2, $report->readingsCreated);
        self::assertSame(0, $report->readingsSkipped);

        $devices = $this->devices()->findForUnit($unit);
        self::assertCount(2, $devices);
        self::assertSame(['123456789', '123456790'], array_map(static fn (MeterDevice $d): string => $d->getNumber(), $devices));
    }

    public function testTheRoomNameBecomesALabelAndNeverAnAssignment(): void
    {
        // „Wohnzimmer" auf einen Raum „Wohnzimmer" abzubilden träfe die Entscheidung an
        // Stelle des Benutzers und unsichtbar.
        self::bootKernel();
        $unit = $this->unit();
        $this->createRoom($unit, 'Wohnzimmer');
        $period = $this->period($unit);

        $this->adoption()->adopt($this->reviewed($unit, $period), null);

        $device = $this->devices()->findByNumber($unit, '123456789');
        self::assertInstanceOf(MeterDevice::class, $device);
        self::assertSame('Wohnzimmer', $device->getLabel());
        self::assertFalse($device->hasRoom());
    }

    public function testEveryValueKeepsItsFindingPlace(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);

        $this->adoption()->adopt($this->reviewed($unit, $period), null);

        $device = $this->devices()->findByNumber($unit, '123456789');
        self::assertInstanceOf(MeterDevice::class, $device);
        self::assertSame(ValueOrigin::Imported, $device->getOrigin());
        self::assertNotNull($device->getSource()?->getPage());

        $reading = $this->readings()->findForDeviceAndPeriod($device, $period);
        self::assertNotNull($reading);
        self::assertSame(ValueOrigin::Imported, $reading->getOrigin());
        self::assertNotNull($reading->getSource()?->getPage());
    }

    public function testTheDeviceKindStartsAsAHeatCostAllocator(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);

        $this->adoption()->adopt($this->reviewed($unit, $period), null);

        $device = $this->devices()->findByNumber($unit, '123456789');
        self::assertInstanceOf(MeterDevice::class, $device);
        self::assertSame(MeterKind::HeatCostAllocator, $device->getKind());
        // Dimensionslos: Ein Heizkostenverteiler liefert keine physikalische Menge.
        self::assertNull($this->readings()->findForDeviceAndPeriod($device, $period)?->getConsumption()->unit);
    }

    public function testTheMarkForAnEstimateAndATenantChangeArrives(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);

        $this->adoption()->adopt($this->reviewed($unit, $period), null);

        // Der zweite Geräteblock des Jahrgangs trägt „LN" und einen Schätzwert.
        $device = $this->devices()->findByNumber($unit, '123456790');
        self::assertInstanceOf(MeterDevice::class, $device);
        $reading = $this->readings()->findForDeviceAndPeriod($device, $period);

        self::assertNotNull($reading);
        self::assertTrue($reading->hasTenantChange());
        self::assertTrue($reading->isEstimated());
    }

    public function testTheRadiatorOutputIsCarriedOver(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);

        $this->adoption()->adopt($this->reviewed($unit, $period), null);

        // Frisch aus der Datenbank gelesen: Die Nachkommastellen kommen von der Spalte,
        // nicht von der Abrechnung.
        $this->service(EntityManagerInterface::class)->clear();

        self::assertSame('1500.00', $this->devices()->findByNumber($unit, '123456789')?->getRadiatorOutput());
    }

    public function testNoInstallationDayIsInvented(): void
    {
        // Die Abrechnung nennt keinen. Ihn aus dem Periodenanfang zu erfinden ergäbe eine
        // Gerätekette, die auf keinem Dokument steht.
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);

        $this->adoption()->adopt($this->reviewed($unit, $period), null);

        $device = $this->devices()->findByNumber($unit, '123456789');
        self::assertNull($device?->getInstalledOn());
        self::assertNull($device?->getRemovedOn());
    }

    public function testAKnownDeviceKeepsItsCorrectedMasterData(): void
    {
        // Was jemand von Hand berichtigt hat, überschreibt der nächste Import nicht.
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $existing = new MeterDevice($unit, '123456789', MeterKind::HeatMeter);
        $existing->setLabel('Von Hand benannt');
        $existing->setRoom($room);
        $this->devices()->save($existing);

        $report = $this->adoption()->adopt($this->reviewed($unit, $this->period($unit)), null);

        self::assertSame(1, $report->devicesCreated);
        $device = $this->devices()->findByNumber($unit, '123456789');
        self::assertInstanceOf(MeterDevice::class, $device);
        self::assertSame('Von Hand benannt', $device->getLabel());
        self::assertSame(MeterKind::HeatMeter, $device->getKind());
        self::assertSame($room->getId(), $device->getRoom()?->getId());
    }

    public function testASecondBillOverTheSamePeriodDoesNotOverwriteTheReading(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);

        $this->adoption()->adopt($this->reviewed($unit, $period), null);
        $device = $this->devices()->findByNumber($unit, '123456789');
        self::assertInstanceOf(MeterDevice::class, $device);
        $first = $this->readings()->findForDeviceAndPeriod($device, $period);

        // Eine zweite Abrechnung über denselben Zeitraum und dieselben Geräte. Der Inhalt
        // muss sich unterscheiden — dieselbe Datei zweimal weist die Aufnahme ab.
        $second = $this->reviewed($unit, $period, 'abrechnung-zweitschrift.pdf', ['Zweitschrift']);
        $report = $this->adoption()->adopt($second, null);

        self::assertSame(0, $report->devicesCreated);
        self::assertSame(0, $report->readingsCreated);
        self::assertSame(2, $report->readingsSkipped);
        self::assertSame($first?->getId(), $this->readings()->findForDeviceAndPeriod($device, $period)?->getId());
    }

    public function testADeviceWithoutAConsumptionStillArisesButWithoutAReading(): void
    {
        // Ein Gerät ist ein Stammdatum; der Verbrauch lässt sich nachtragen. Eine Ablesung
        // ohne Zahl wäre dagegen eine leere Behauptung.
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);
        // Die Pflichtangaben müssen dastehen, sonst verweigert die Übernahme den Dienst.
        // Das Gerät bleibt ohne Verbrauchsangabe — genau darum geht es hier.
        /** @var list<list<string>> $pages */
        $pages = [
            [
                'Techem',
                'Heizkostenabrechnung',
                'Abrechnungszeitraum: 01.12.2024 - 30.11.2025',
                'Gesamtkosten: 1.100,75 EUR',
                'Vorauszahlungen: 1.020,00 EUR',
            ],
            ['Gerät 555555555'],
        ];
        $document = $this->reviewedPages($unit, $period, $pages);

        $report = $this->adoption()->adopt($document, null);

        self::assertSame(1, $report->devicesCreated);
        self::assertSame(0, $report->readingsCreated);
        self::assertNotNull($this->devices()->findByNumber($unit, '555555555'));
    }

    public function testAConsumptionThatIsNoNumberBecomesNoReading(): void
    {
        // Die Prüfmaske lässt so etwas nicht durch. Steht es trotzdem am Wert, entsteht
        // keine Ablesung — eine Null einzusetzen wäre ein erfundener Verbrauch.
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);
        $document = $this->reviewed($unit, $period);

        foreach ($document->getValues() as $value) {
            if (BillingField::ConsumptionUnits === $value->getField()) {
                $value->correct('etwa vierhundert', new \DateTimeImmutable('2026-09-04'), null);
            }
        }

        $report = $this->adoption()->adopt($document, null);

        self::assertSame(2, $report->devicesCreated);
        self::assertSame(0, $report->readingsCreated);
        self::assertSame(2, $report->readingsSkipped);
    }

    /**
     * @param list<string> $extraLines zusätzliche Zeilen, damit sich die Prüfsumme ändert
     */
    private function reviewed(Unit $unit, BillingPeriod $period, string $name = 'abrechnung.pdf', array $extraLines = []): BillingDocument
    {
        $pages = SampleBilling::firstYear();

        if ([] !== $extraLines) {
            $pages[] = $extraLines;
        }

        return $this->reviewedPages($unit, $period, $pages, $name);
    }

    /**
     * @param list<list<string>> $pages
     */
    private function reviewedPages(Unit $unit, BillingPeriod $period, array $pages, string $name = 'abrechnung.pdf'): BillingDocument
    {
        $outcome = $this->import()->import([SampleBilling::upload($pages, $name)], $unit, $period, null);
        $document = $outcome->document;

        self::assertNotNull($document, (string) $outcome->refusal);

        foreach ($document->getValues() as $value) {
            $this->review()->confirm($value);
        }

        return $document;
    }

    private function period(Unit $unit): BillingPeriod
    {
        // Gesucht statt zwischengespeichert: Ein Speicher über den Test hinaus gäbe dem
        // nächsten Test eine Periode aus einer Datenbank, die es nicht mehr gibt.
        return $this->service(BillingPeriodRepository::class)->findOneBy(['unit' => $unit]) ?? $this->createPeriod($unit);
    }

    private function createPeriod(Unit $unit): BillingPeriod
    {
        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2025-11-30', new \DateTimeZone('UTC')),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function archive(): string
    {
        return (string) static::getContainer()->getParameter('app.billing_document.directory');
    }

    private function devices(): MeterDeviceRepository
    {
        return $this->service(MeterDeviceRepository::class);
    }

    private function readings(): MeterReadingRepository
    {
        return $this->service(MeterReadingRepository::class);
    }

    private function adoption(): BillingDocumentAdoption
    {
        return $this->service(BillingDocumentAdoption::class);
    }

    private function review(): BillingDocumentReview
    {
        return $this->service(BillingDocumentReview::class);
    }

    private function import(): BillingImportService
    {
        return $this->service(BillingImportService::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
