<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Enum\BillingField;
use App\ValueObject\AdoptionReport;
use App\ValueObject\ImportSummary;
use App\ValueObject\ReviewPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Der Stand einer Prüfung und das Ergebnis einer Übernahme.
 *
 * Offen ist nicht erledigt. Solange eine Angabe offen ist, hat sie noch niemand
 * angesehen. Sie mitzuzählen wäre die ungeprüfte Übernahme, die ausgeschlossen sein soll.
 */
#[CoversClass(ImportSummary::class)]
#[CoversClass(AdoptionReport::class)]
#[CoversClass(ReviewPage::class)]
final class ImportSummaryTest extends TestCase
{
    public function testOnlyConfirmedAndCorrectedValuesCount(): void
    {
        $summary = new ImportSummary(open: 2, confirmed: 5, corrected: 3, discarded: 1);

        self::assertSame(11, $summary->total());
        self::assertSame(8, $summary->counting());
    }

    public function testAnOpenValueBlocksTheAdoption(): void
    {
        $summary = new ImportSummary(open: 1, confirmed: 5, corrected: 0, discarded: 0);

        self::assertFalse($summary->isSettled());
        self::assertFalse($summary->isComplete());
    }

    public function testAMissingMandatoryFieldBlocksTheAdoption(): void
    {
        $summary = new ImportSummary(
            open: 0,
            confirmed: 5,
            corrected: 0,
            discarded: 0,
            missing: [BillingField::AdvancePayments],
        );

        self::assertTrue($summary->isSettled());
        self::assertFalse($summary->isComplete());
    }

    public function testEverythingSettledAndNothingMissingIsComplete(): void
    {
        $summary = new ImportSummary(open: 0, confirmed: 4, corrected: 2, discarded: 1);

        self::assertTrue($summary->isComplete());
    }

    public function testAReportWithoutACategoryIsIncomplete(): void
    {
        $report = new AdoptionReport(1, [BillingField::BaseCosts], 3);

        self::assertFalse($report->isComplete());
        self::assertSame(1, $report->costsCreated);
        self::assertSame(3, $report->kept);
    }

    public function testAReportThatCreatedEverythingIsComplete(): void
    {
        self::assertTrue((new AdoptionReport(2))->isComplete());
    }

    public function testAPageWithoutANumberHoldsWhatSomebodyAdded(): void
    {
        self::assertTrue((new ReviewPage(null, []))->isAdded());
        self::assertFalse((new ReviewPage(1, []))->isAdded());
    }
}
