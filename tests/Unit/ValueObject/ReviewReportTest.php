<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\Tests\Support\BuildsReviewInput;
use App\ValueObject\Money;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewReport;
use PHPUnit\Framework\TestCase;

/**
 * Der Bericht der Abrechnungsprüfung.
 *
 * Bestandene Prüfungen werden gezählt, nicht aufgeführt. Ein Bericht, der jede von ihnen
 * einzeln nennt, versteckt die drei, auf die es ankommt.
 *
 * Das Schwerste steht oben. Wer einen Bericht überfliegt, liest die ersten drei Zeilen.
 */
final class ReviewReportTest extends TestCase
{
    use BuildsReviewInput;

    public function testTheHeaviestFindingComesFirst(): void
    {
        $report = $this->report([
            $this->finding('estimates', FindingSeverity::Info),
            $this->finding('totals', FindingSeverity::Critical),
            $this->finding('device_coverage', FindingSeverity::Notice),
            $this->finding('advance_payments', FindingSeverity::Remarkable),
        ]);

        self::assertSame(
            ['totals', 'advance_payments', 'device_coverage', 'estimates'],
            array_map(static fn (ReviewFinding $f): string => $f->rule, $report->findings()),
        );
        self::assertSame(FindingSeverity::Critical, $report->heaviest());
    }

    public function testPassedChecksAreCountedAndNotListed(): void
    {
        $report = $this->report([
            $this->finding('totals', FindingSeverity::Normal),
            $this->finding('split', FindingSeverity::Normal),
            $this->finding('balance', FindingSeverity::Critical),
        ]);

        self::assertSame(3, $report->checksRun());
        self::assertCount(1, $report->findings());
        self::assertSame(2, $report->countOf(FindingSeverity::Normal));
        self::assertFalse($report->isClean());
    }

    public function testAReportWithoutFindingsIsClean(): void
    {
        $report = $this->report([$this->finding('totals', FindingSeverity::Normal)]);

        self::assertTrue($report->isClean());
        self::assertSame(FindingSeverity::Normal, $report->heaviest());
    }

    public function testAReportWithoutAnyResultIsCleanToo(): void
    {
        $report = $this->report([]);

        self::assertTrue($report->isClean());
        self::assertSame(0, $report->checksRun());
        self::assertSame(FindingSeverity::Normal, $report->heaviest());
    }

    public function testTheSummaryListsAllFiveGrades(): void
    {
        self::assertCount(5, $this->report([])->severities());
    }

    public function testEveryGradeCarriesAToneAndALabel(): void
    {
        foreach (FindingSeverity::cases() as $severity) {
            self::assertSame('severity.'.$severity->value, $severity->label());
            self::assertNotSame('', $severity->tone());
        }

        self::assertFalse(FindingSeverity::Normal->isFinding());
        self::assertTrue(FindingSeverity::Info->isFinding());
    }

    public function testAFindingNamesItsTextAndItsRule(): void
    {
        $finding = $this->finding('totals', FindingSeverity::Critical);

        self::assertSame('review.finding.totals.critical', $finding->message());
        self::assertSame('review.rule.totals', $finding->label());
    }

    public function testAFindingWithoutAmountsHasNoDifference(): void
    {
        $finding = $this->finding('period', FindingSeverity::Critical);

        self::assertNull($finding->difference());
        self::assertNull($finding->quantityDifference());
    }

    public function testARoundingDifferenceStaysUnderTheThreshold(): void
    {
        $thresholds = $this->thresholds('0.50');

        self::assertTrue($thresholds->isRounding(Money::of('0.49', 'EUR')));
        self::assertTrue($thresholds->isRounding(Money::of('-0.50', 'EUR')));
        self::assertFalse($thresholds->isRounding(Money::of('0.51', 'EUR')));
    }

    public function testADisabledRuleIsNotAllowed(): void
    {
        $thresholds = $this->thresholds(disabled: ['estimates']);

        self::assertFalse($thresholds->allows('estimates'));
        self::assertTrue($thresholds->allows('totals'));
    }

    public function testTheInputReadsOnlyValuesOfTheMatchingKind(): void
    {
        // Ein Textfeld als Betrag zu lesen ergäbe eine Zahl, die niemand eingetragen hat.
        $input = $this->reviewInput($this->soundFields());

        self::assertSame('1000.00', $input->moneyOf(BillingField::TotalCosts)?->amount);
        self::assertNull($input->moneyOf(BillingField::DistributionKey));
        self::assertNull($input->textOf(BillingField::TotalCosts));
        self::assertSame('60/40', $input->textOf(BillingField::DistributionKey));
        self::assertSame('2024-12-01', $input->dateOf(BillingField::PeriodStart)?->format('Y-m-d'));
        self::assertSame('EUR', $input->currency());
    }

    public function testAnUnreadableDateGivesNothing(): void
    {
        $input = $this->reviewInput([BillingField::PeriodStart->value => '1. Dezember']);

        self::assertNull($input->dateOf(BillingField::PeriodStart));
    }

    /**
     * @param list<ReviewFinding> $results
     */
    private function report(array $results): ReviewReport
    {
        return new ReviewReport($this->reviewPeriod(), null, $results, new \DateTimeImmutable('2026-09-04 12:00:00'));
    }

    private function finding(string $rule, FindingSeverity $severity): ReviewFinding
    {
        return new ReviewFinding($rule, $severity);
    }
}
