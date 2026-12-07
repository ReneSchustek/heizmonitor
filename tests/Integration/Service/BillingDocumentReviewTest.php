<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\Unit;
use App\Enum\BillingDocumentState;
use App\Enum\BillingField;
use App\Enum\BillingValueState;
use App\Service\BillingDocumentReview;
use App\Service\BillingImportService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\SampleBilling;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Prüfmaske.
 *
 * Eine Korrektur ergänzt, sie ersetzt nicht. Der erkannte Wert steht danach immer noch
 * da — sonst wäre nach zwei Jahren nicht mehr zu sagen, ob eine Zahl auf der Abrechnung
 * steht oder jemand sie eingetragen hat.
 *
 * Was nicht erkannt wurde, bleibt leer. Es wird hervorgehoben und lässt sich von Hand
 * nachtragen; hergeleitet wird nichts.
 */
final class BillingDocumentReviewTest extends KernelTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    protected function tearDown(): void
    {
        SampleBilling::purge($this->archive());
        parent::tearDown();
    }

    public function testAConfirmedValueCountsAndKeepsItsDetectedValue(): void
    {
        self::bootKernel();
        $value = $this->valueOf($this->document(), BillingField::TotalCosts);

        $this->review()->confirm($value);

        self::assertSame(BillingValueState::Confirmed, $value->getState());
        self::assertSame('1100.75', $value->effectiveValue());
        self::assertNull($value->getCorrectedValue());
    }

    public function testACorrectionStandsBesideTheDetectedValue(): void
    {
        self::bootKernel();
        $user = $this->createUser('reviewer@example.org');
        $value = $this->valueOf($this->document(), BillingField::TotalCosts);

        $refusal = $this->review()->correct($value, '1.100,80', $user);

        self::assertNull($refusal);
        self::assertSame('1100.75', $value->getDetectedValue());
        self::assertSame('1100.80', $value->getCorrectedValue());
        self::assertSame($user->getId(), $value->getCorrectedBy()?->getId());
        self::assertNotNull($value->getCorrectedAt());
    }

    public function testACorrectionThatIsNoValueIsRefused(): void
    {
        self::bootKernel();
        $value = $this->valueOf($this->document(), BillingField::TotalCosts);

        $refusal = $this->review()->correct($value, 'ungefähr tausend', null);

        self::assertSame('billing.document.value.unreadable', $refusal);
        // Der erkannte Wert bleibt unangetastet, und der Zustand auch.
        self::assertSame(BillingValueState::Detected, $value->getState());
        self::assertNull($value->getCorrectedValue());
    }

    public function testADiscardedValueCountsForNothing(): void
    {
        self::bootKernel();
        $value = $this->valueOf($this->document(), BillingField::EstimatedValue);

        $this->review()->discard($value);

        self::assertSame(BillingValueState::Discarded, $value->getState());
        self::assertFalse($value->counts());
    }

    public function testAMissingMandatoryFieldIsNamed(): void
    {
        self::bootKernel();
        // Der erste Jahrgang enthält alle Pflichtangaben. Für die Prüfung wird eine davon
        // verworfen.
        $document = $this->document();
        $this->review()->discard($this->valueOf($document, BillingField::AdvancePayments));

        self::assertSame([BillingField::AdvancePayments], $this->review()->missingIn($document));
    }

    public function testAnAddedValueFillsTheGapAndShowsThatItWasAdded(): void
    {
        self::bootKernel();
        $document = $this->document();
        $this->review()->discard($this->valueOf($document, BillingField::AdvancePayments));

        $refusal = $this->review()->add($document, BillingField::AdvancePayments, '1.020,00', null);

        self::assertNull($refusal);
        self::assertSame([], $this->review()->missingIn($document));

        $added = $this->valuesOf($document, BillingField::AdvancePayments);
        $latest = end($added);
        self::assertInstanceOf(BillingDocumentValue::class, $latest);
        self::assertTrue($latest->isAdded());
        self::assertSame('1020.00', $latest->effectiveValue());
    }

    public function testAnAddedValueThatIsNoValueIsRefused(): void
    {
        self::bootKernel();
        $document = $this->document();

        self::assertSame(
            'billing.document.value.unreadable',
            $this->review()->add($document, BillingField::PeriodStart, 'irgendwann', null),
        );
    }

    public function testTheSummaryCountsWhatWasDecided(): void
    {
        self::bootKernel();
        $document = $this->document();
        $review = $this->review();

        $before = $review->summaryOf($document);
        self::assertSame($before->total(), $before->open);
        self::assertSame(0, $before->counting());

        $review->confirm($this->valueOf($document, BillingField::TotalCosts));
        $review->correct($this->valueOf($document, BillingField::BaseCosts), '412,60', null);
        $review->discard($this->valueOf($document, BillingField::EstimatedValue));

        $after = $review->summaryOf($document);

        self::assertSame(1, $after->confirmed);
        self::assertSame(1, $after->corrected);
        self::assertSame(1, $after->discarded);
        self::assertSame($before->total(), $after->total());
        self::assertFalse($after->isSettled());
    }

    public function testTheValuesAreGroupedByThePageTheyStandOn(): void
    {
        self::bootKernel();

        $pages = $this->review()->pagesOf($this->document());

        self::assertSame([1, 2, 3], array_map(static fn ($page): ?int => $page->page, $pages));

        foreach ($pages as $page) {
            foreach ($page->values as $value) {
                self::assertSame($page->page, $value->getPage());
            }
        }
    }

    public function testAddedValuesStandInTheirOwnGroupWithoutAPage(): void
    {
        self::bootKernel();
        $document = $this->document();
        $this->review()->add($document, BillingField::DistributionKey, '50/50', null);

        $pages = $this->review()->pagesOf($document);
        $last = end($pages);

        self::assertNotFalse($last);
        self::assertTrue($last->isAdded());
        self::assertCount(1, $last->values);
    }

    public function testAnAddedValueIsTheFirstOneInAnEmptyDocument(): void
    {
        self::bootKernel();
        // Ein Dokument des richtigen Hauses, in dem keine der gesuchten Beschriftungen
        // steht: erkannt wird nichts, und alles ist von Hand nachzutragen.
        $outcome = $this->import()->import(
            [SampleBilling::upload([['Techem', 'Abrechnungszeitraum steht hier nicht.']], 'leer.pdf')],
            $this->unit(),
            null,
            null,
        );
        $document = $outcome->document;
        self::assertNotNull($document, (string) $outcome->refusal);
        self::assertCount(0, $document->getValues());

        self::assertNull($this->review()->add($document, BillingField::TotalCosts, '1.100,75', null));

        $values = $document->getValues();
        self::assertCount(1, $values);
        self::assertSame(0, $values[0]->getSequence());
    }

    public function testARejectedDocumentKeepsItsOriginal(): void
    {
        self::bootKernel();
        $document = $this->document();

        self::assertNull($this->review()->reject($document));
        self::assertSame(BillingDocumentState::Rejected, $document->getState());
        // Verworfen heißt „gilt nicht", nicht „ist weg": Das Original bleibt archiviert und
        // lässt sich erneut auswerten.
        self::assertFalse($this->import()->reread($document)->isRefused());
    }

    public function testAnAdoptedDocumentIsNotRejected(): void
    {
        self::bootKernel();
        $document = $this->document();
        $document->adopt($this->service(ClockInterface::class)->now(), null);

        self::assertSame('billing.document.refused.adopted', $this->review()->reject($document));
    }

    public function testTheValuesOfAnAdoptedDocumentNoLongerChange(): void
    {
        self::bootKernel();
        $document = $this->document();
        $value = $this->valueOf($document, BillingField::TotalCosts);
        $document->adopt($this->service(ClockInterface::class)->now(), null);
        $count = \count($document->getValues());

        $review = $this->review();
        $locked = 'billing.document.refused.adopted';

        self::assertSame($locked, $review->confirm($value));
        self::assertSame($locked, $review->correct($value, '1,00', null));
        self::assertSame($locked, $review->discard($value));
        self::assertSame($locked, $review->add($document, BillingField::TotalCosts, '1,00', null));
        self::assertSame(BillingValueState::Detected, $value->getState());
        self::assertCount($count, $document->getValues());
    }

    private function valueOf(BillingDocument $document, BillingField $field): BillingDocumentValue
    {
        $values = $this->valuesOf($document, $field);

        self::assertNotSame([], $values, $field->value.' wurde nicht erkannt.');

        return $values[0];
    }

    /**
     * @return list<BillingDocumentValue>
     */
    private function valuesOf(BillingDocument $document, BillingField $field): array
    {
        return array_values(array_filter(
            $document->getValues(),
            static fn (BillingDocumentValue $value): bool => $value->getField() === $field,
        ));
    }

    private function document(): BillingDocument
    {
        $outcome = $this->import()->import(
            [SampleBilling::upload(SampleBilling::firstYear())],
            $this->unit(),
            null,
            null,
        );
        $document = $outcome->document;

        self::assertNotNull($document, (string) $outcome->refusal);

        return $document;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function archive(): string
    {
        return static::getContainer()->getParameter('app.billing_document.directory');
    }

    private function review(): BillingDocumentReview
    {
        return $this->service(BillingDocumentReview::class);
    }

    private function import(): BillingImportService
    {
        return $this->service(BillingImportService::class);
    }
}
