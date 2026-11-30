<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\CostCategory;
use App\Entity\Property;
use App\Entity\Unit;
use App\Enum\BillingDocumentState;
use App\Enum\BillingField;
use App\Enum\CostKind;
use App\Enum\ValueOrigin;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Service\BillingDocumentAdoption;
use App\Service\BillingDocumentReview;
use App\Service\BillingImportService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\SampleBilling;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Übernahme.
 *
 * Erst hier entsteht etwas. Solange auch nur eine Angabe offen ist, verweigert sie den
 * Dienst — ein offener Wert ist einer, den noch niemand angesehen hat.
 *
 * Ein Teilerfolg wird als Teilerfolg gemeldet. Fehlt die passende Kostenart, entsteht
 * kein Posten, und das steht im Ergebnis.
 */
final class BillingDocumentAdoptionTest extends KernelTestCase
{
    use CreatesStructure;

    protected function tearDown(): void
    {
        SampleBilling::purge($this->archive());
        parent::tearDown();
    }

    public function testADocumentWithoutAPeriodIsNotAdopted(): void
    {
        self::bootKernel();
        $document = $this->reviewed($this->unit());

        self::assertSame('billing.document.refused.no_period', $this->adoption()->refusalFor($document));
    }

    public function testAnOpenValueBlocksTheAdoption(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->imported($unit);
        $document->setPeriod($this->period($unit));

        self::assertSame('billing.document.refused.open_values', $this->adoption()->refusalFor($document));
    }

    public function testAMissingMandatoryFieldBlocksTheAdoption(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->imported($unit);
        $document->setPeriod($this->period($unit));

        foreach ($document->getValues() as $value) {
            $this->review()->discard($value);
        }

        self::assertSame('billing.document.refused.missing', $this->adoption()->refusalFor($document));
    }

    public function testAClosedPeriodBlocksTheAdoption(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit);
        $period->close(new \DateTimeImmutable('2026-09-03 10:00:00'));

        $document = $this->reviewed($unit);
        $document->setPeriod($period);

        self::assertSame('billing.document.refused.period_locked', $this->adoption()->refusalFor($document));
    }

    public function testAnAdoptedDocumentIsNotAdoptedTwice(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->reviewed($unit);
        $document->setPeriod($this->period($unit));
        $this->categories($unit->getProperty());

        $this->adoption()->adopt($document, null);

        self::assertSame('billing.document.refused.not_ready', $this->adoption()->refusalFor($document));
    }

    public function testTheCostsAreCreatedWithTheirFindingPlace(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->reviewed($unit);
        $period = $this->period($unit);
        $document->setPeriod($period);
        $this->categories($unit->getProperty());

        $report = $this->adoption()->adopt($document, null);

        self::assertTrue($report->isComplete());
        self::assertSame(2, $report->costsCreated);
        self::assertSame(BillingDocumentState::Confirmed, $document->getState());

        $costs = $this->service(CostRepository::class)->findForPeriod($period);
        self::assertCount(2, $costs);

        foreach ($costs as $cost) {
            self::assertSame(ValueOrigin::Imported, $cost->getOrigin());
            $source = $cost->getSource();
            self::assertInstanceOf(BillingDocumentValue::class, $source);
            // Von der Zahl bis zur Seite im Original — das ist der ganze Zweck.
            self::assertNotNull($source->getPage());
            self::assertSame($document->getId(), $source->getDocument()->getId());
        }
    }

    public function testACorrectedAmountIsTheOneThatCounts(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->imported($unit);
        $period = $this->period($unit);
        $document->setPeriod($period);
        $this->categories($unit->getProperty());

        foreach ($document->getValues() as $value) {
            if (BillingField::BaseCosts === $value->getField()) {
                $this->review()->correct($value, '400,00', null);

                continue;
            }

            $this->review()->confirm($value);
        }

        $this->adoption()->adopt($document, null);

        $amounts = array_map(
            static fn ($cost): string => $cost->getAmount()->amount,
            $this->service(CostRepository::class)->findForPeriod($period),
        );

        self::assertContains('400.00', $amounts);
        // Der erkannte Wert bleibt daneben stehen und ist weiterhin ablesbar.
        self::assertSame('412.55', $this->valueOf($document, BillingField::BaseCosts)->getDetectedValue());
    }

    public function testADiscardedAmountBecomesNoCost(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->imported($unit);
        $period = $this->period($unit);
        $document->setPeriod($period);
        $this->categories($unit->getProperty());

        foreach ($document->getValues() as $value) {
            if (BillingField::BaseCosts === $value->getField()) {
                $this->review()->discard($value);

                continue;
            }

            $this->review()->confirm($value);
        }

        $report = $this->adoption()->adopt($document, null);

        self::assertSame(1, $report->costsCreated);
    }

    public function testAMissingCategoryIsReportedAsAPartialResult(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->reviewed($unit);
        $document->setPeriod($this->period($unit));

        // Nur eine der beiden Kostenarten ist angelegt. Für die andere entsteht kein Posten
        // — und das wird gesagt, statt es zu verschweigen.
        $this->category($unit->getProperty(), 'Nahwärme Grundpreis', CostKind::Base);

        $report = $this->adoption()->adopt($document, null);

        self::assertFalse($report->isComplete());
        self::assertSame(1, $report->costsCreated);
        self::assertSame([BillingField::ConsumptionCosts], $report->withoutCategory);
    }

    public function testValuesWithoutATargetStayAtTheDocument(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->reviewed($unit);
        $document->setPeriod($this->period($unit));
        $this->categories($unit->getProperty());

        $report = $this->adoption()->adopt($document, null);

        // Gerätenummern, Verbrauchseinheiten und Vorauszahlungen werden kein Kostenposten.
        // Sie bleiben am Dokument stehen und sind dort abzulesen.
        self::assertGreaterThan(0, $report->kept);
    }

    public function testAnAmountThatCannotBeCalculatedBecomesNoCost(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $document = $this->imported($unit);
        $document->setPeriod($this->period($unit));
        $this->categories($unit->getProperty());

        foreach ($document->getValues() as $value) {
            $this->review()->confirm($value);
        }

        // Am Dienst vorbei eingetragen — so entsteht es im Betrieb nicht. Genau deshalb
        // muss die Übernahme es aushalten, statt mitten im Vorgang abzubrechen und die
        // Hälfte der Posten anzulegen.
        $this->valueOf($document, BillingField::BaseCosts)
            ->correct('kein Betrag', new \DateTimeImmutable('2026-09-03 12:00:00'), null);

        $report = $this->adoption()->adopt($document, null);

        self::assertSame(1, $report->costsCreated);
    }

    public function testAdoptingSomethingThatMayNotBeAdoptedIsAProgrammingError(): void
    {
        self::bootKernel();
        $document = $this->reviewed($this->unit());

        $this->expectException(\LogicException::class);

        $this->adoption()->adopt($document, null);
    }

    private function valueOf(BillingDocument $document, BillingField $field): BillingDocumentValue
    {
        foreach ($document->getValues() as $value) {
            if ($value->getField() === $field) {
                return $value;
            }
        }

        throw new \LogicException($field->value.' wurde nicht erkannt.');
    }

    /**
     * Ein eingelesenes Dokument, bei dem über jede Angabe entschieden ist.
     */
    private function reviewed(Unit $unit): BillingDocument
    {
        $document = $this->imported($unit);

        foreach ($document->getValues() as $value) {
            $this->review()->confirm($value);
        }

        return $document;
    }

    private function imported(Unit $unit): BillingDocument
    {
        $outcome = $this->import()->import([SampleBilling::upload(SampleBilling::firstYear())], $unit, null, null);
        $document = $outcome->document;

        self::assertNotNull($document, (string) $outcome->refusal);

        return $document;
    }

    private function categories(Property $property): void
    {
        $this->category($property, 'Nahwärme Grundpreis', CostKind::Base);
        $this->category($property, 'Nahwärme Arbeitspreis', CostKind::Consumption);
    }

    private function category(Property $property, string $name, CostKind $kind): CostCategory
    {
        $category = new CostCategory($property, $name, $kind);
        $this->service(CostCategoryRepository::class)->save($category);

        return $category;
    }

    private function period(Unit $unit): BillingPeriod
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
        return static::getContainer()->getParameter('app.billing_document.directory');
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
