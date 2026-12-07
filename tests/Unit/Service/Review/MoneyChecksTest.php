<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Review;

use App\Enum\BillingField;
use App\Enum\CostKind;
use App\Enum\FindingSeverity;
use App\Service\Review\AdvancePaymentsCheck;
use App\Service\Review\BalanceCheck;
use App\Service\Review\DistributionKeyCheck;
use App\Service\Review\SplitCheck;
use App\Service\Review\TotalsCheck;
use App\Tests\Support\BuildsReviewInput;
use PHPUnit\Framework\TestCase;

/**
 * Die Prüfungen, die mit Beträgen rechnen.
 *
 * Eine um 12,40 € verfälschte Abrechnung muss die Summenprüfung finden, und die Differenz
 * muss stimmen. Eine Prüfung, die nur „passt nicht" sagt, zwingt den Leser, die Rechnung
 * selbst zu suchen.
 *
 * Rundungsdifferenzen unter der Schwelle sind kein Befund. Ein Bericht mit vierzig
 * Ein-Cent-Befunden wird nicht gelesen.
 */
final class MoneyChecksTest extends TestCase
{
    use BuildsReviewInput;

    public function testTheSumOfThePostsIsCheckedAgainstTheStatedTotal(): void
    {
        // Die Posten ergeben 1.012,40 €, das Dokument weist 1.000,00 € aus.
        $input = $this->reviewInput($this->soundFields(), [
            $this->cost('Grundkosten', CostKind::Base, '400.00'),
            $this->cost('Verbrauchskosten', CostKind::Consumption, '612.40'),
        ]);

        $finding = (new TotalsCheck())->check($input)[0];

        self::assertSame(FindingSeverity::Critical, $finding->severity);
        self::assertSame('1000.00', $finding->expected?->amount);
        self::assertSame('1012.40', $finding->actual?->amount);
        self::assertSame('12.40', $finding->difference()?->amount);
        self::assertNotNull($finding->source);
    }

    public function testACentUnderTheThresholdIsNoFinding(): void
    {
        $input = $this->reviewInput($this->soundFields(), [
            $this->cost('Grundkosten', CostKind::Base, '400.00'),
            $this->cost('Verbrauchskosten', CostKind::Consumption, '600.01'),
        ]);

        $finding = (new TotalsCheck())->check($input)[0];

        self::assertSame(FindingSeverity::Normal, $finding->severity);
        self::assertFalse($finding->isFinding());
        self::assertNull($finding->source);
    }

    public function testWithoutPostsTheSumCannotBeChecked(): void
    {
        $finding = (new TotalsCheck())->check($this->reviewInput($this->soundFields()))[0];

        self::assertSame(FindingSeverity::Notice, $finding->severity);
        self::assertSame('totals', $finding->rule);
    }

    public function testTheTwoSharesMustAddUpToTheTotal(): void
    {
        $fields = $this->soundFields();
        $fields[BillingField::ConsumptionCosts->value] = '650.00';

        $finding = (new SplitCheck())->check($this->reviewInput($fields))[0];

        self::assertSame(FindingSeverity::Critical, $finding->severity);
        self::assertSame('50.00', $finding->difference()?->amount);
    }

    public function testASoundSplitIsNoFinding(): void
    {
        self::assertSame(FindingSeverity::Normal, (new SplitCheck())->check($this->reviewInput($this->soundFields()))[0]->severity);
    }

    public function testWithoutTheThreeAmountsTheSplitCannotBeChecked(): void
    {
        self::assertSame(FindingSeverity::Notice, (new SplitCheck())->check($this->reviewInput())[0]->severity);
    }

    public function testTheDistributionKeyIsRecalculated(): void
    {
        // „60/40" bei 1.000 € Gesamtkosten verlangt 600 € Verbrauchskosten — sie stimmen.
        self::assertSame(
            FindingSeverity::Normal,
            (new DistributionKeyCheck())->check($this->reviewInput($this->soundFields()))[0]->severity,
        );
    }

    public function testAKeyThatDoesNotMatchTheAmountsIsAFinding(): void
    {
        $fields = $this->soundFields();
        $fields[BillingField::DistributionKey->value] = '70 % nach Verbrauch, 30 % nach Wohnfläche';

        $finding = (new DistributionKeyCheck())->check($this->reviewInput($fields))[0];

        self::assertSame(FindingSeverity::Remarkable, $finding->severity);
        self::assertSame('700.00', $finding->expected?->amount);
        self::assertSame('600.00', $finding->actual?->amount);
        self::assertSame('70', $finding->params['%share%']);
    }

    public function testTheConsumptionShareMayBeNamedSecond(): void
    {
        $fields = $this->soundFields();
        $fields[BillingField::DistributionKey->value] = '40 % nach Wohnfläche, 60 % nach Verbrauch';

        $finding = (new DistributionKeyCheck())->check($this->reviewInput($fields))[0];

        self::assertSame('60', $finding->params['%share%']);
        self::assertSame(FindingSeverity::Normal, $finding->severity);
    }

    public function testAKeyThatDoesNotAddUpToAHundredIsNotRead(): void
    {
        // „70/40" ist kein Schlüssel. Ihn zu deuten hieße, eine Zahl zu erfinden.
        $fields = $this->soundFields();
        $fields[BillingField::DistributionKey->value] = '70/40';

        self::assertSame(
            FindingSeverity::Notice,
            (new DistributionKeyCheck())->check($this->reviewInput($fields))[0]->severity,
        );
    }

    public function testAKeyWithoutAConsumptionShareIsNotRead(): void
    {
        // „0/100" nennt keinen Verbrauchsanteil; daraus einen zu machen hieße, ihn zu
        // erfinden.
        $fields = $this->soundFields();
        $fields[BillingField::DistributionKey->value] = '0/100';

        self::assertSame(
            FindingSeverity::Notice,
            (new DistributionKeyCheck())->check($this->reviewInput($fields))[0]->severity,
        );
    }

    public function testWithoutAKeyNothingIsChecked(): void
    {
        self::assertSame(FindingSeverity::Notice, (new DistributionKeyCheck())->check($this->reviewInput())[0]->severity);
    }

    public function testTheOwnPaymentsAreHeldAgainstTheStatedOnes(): void
    {
        $input = $this->reviewInput($this->soundFields(), payments: $this->payments('960.00'));

        $finding = (new AdvancePaymentsCheck())->check($input)[0];

        self::assertSame(FindingSeverity::Remarkable, $finding->severity);
        self::assertSame('1020.00', $finding->expected?->amount);
        self::assertSame('960.00', $finding->actual?->amount);
        self::assertSame('12', $finding->params['%months%']);
    }

    public function testMatchingPaymentsAreNoFinding(): void
    {
        self::assertSame(
            FindingSeverity::Normal,
            (new AdvancePaymentsCheck())->check($this->reviewInput($this->soundFields()))[0]->severity,
        );
    }

    public function testAnIncompletePaymentSeriesIsNotHeldAgainstTheDocument(): void
    {
        // Sonst meldete die Prüfung einen Fehlbetrag, den es nicht gibt.
        $input = $this->reviewInput($this->soundFields(), payments: $this->payments('850.00', 10, 2));

        $finding = (new AdvancePaymentsCheck())->check($input)[0];

        self::assertSame(FindingSeverity::Notice, $finding->severity);
        self::assertSame([], $finding->params);
    }

    public function testTheBalanceIsRecalculatedFromTheTwoAmountsAbove(): void
    {
        // 1.000 € minus 1.020 € ergibt 20 € Guthaben — das Dokument weist genau das aus.
        self::assertSame(FindingSeverity::Normal, (new BalanceCheck())->check($this->reviewInput($this->soundFields()))[0]->severity);
    }

    public function testAStatedAdditionalPaymentIsCheckedJustTheSame(): void
    {
        $fields = $this->soundFields();
        unset($fields[BillingField::Credit->value]);
        $fields[BillingField::AdvancePayments->value] = '900.00';
        $fields[BillingField::AdditionalPayment->value] = '80.00';

        $finding = (new BalanceCheck())->check($this->reviewInput($fields, payments: $this->payments('900.00')))[0];

        self::assertSame(FindingSeverity::Critical, $finding->severity);
        self::assertSame('80.00', $finding->expected?->amount);
        self::assertSame('100.00', $finding->actual?->amount);
    }

    public function testWithoutAStatedBalanceNothingIsChecked(): void
    {
        $fields = $this->soundFields();
        unset($fields[BillingField::Credit->value]);

        self::assertSame(FindingSeverity::Notice, (new BalanceCheck())->check($this->reviewInput($fields))[0]->severity);
    }

    public function testEveryRuleKeepsItsKey(): void
    {
        // Der Schlüssel steht im Bericht und in den Einstellungen; er ändert sich nicht.
        self::assertSame('totals', (new TotalsCheck())->key());
        self::assertSame('split', (new SplitCheck())->key());
        self::assertSame('distribution_key', (new DistributionKeyCheck())->key());
        self::assertSame('advance_payments', (new AdvancePaymentsCheck())->key());
        self::assertSame('balance', (new BalanceCheck())->key());
    }
}
