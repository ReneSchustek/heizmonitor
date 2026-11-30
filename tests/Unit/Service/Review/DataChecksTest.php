<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Review;

use App\Entity\BillingDocumentValue;
use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\Service\Review\ConsumptionJumpCheck;
use App\Service\Review\ContradictionCheck;
use App\Service\Review\EstimateCheck;
use App\Service\Review\MissingFieldsCheck;
use App\Tests\Support\BuildsReviewInput;
use App\ValueObject\Quantity;
use App\ValueObject\ReviewInput;
use PHPUnit\Framework\TestCase;

/**
 * Die Prüfungen, die die Datenlage betreffen.
 *
 * Das Leitbeispiel steht hier: 313 Einheiten im einen, 643 im nächsten
 * Abrechnungsjahr. Die Prüfung stellt den Sprung fest — sie sagt nicht, woran er liegt.
 *
 * Ein Schätzwert ist kein Fehler, aber die häufigste Erklärung für so einen Sprung. Wer
 * den Anteil nicht kennt, sucht die Ursache anderswo.
 */
final class DataChecksTest extends TestCase
{
    use BuildsReviewInput;

    public function testWithoutEstimatesThereIsNoFinding(): void
    {
        $room = $this->reviewRoom('Wohnzimmer', 1);
        $input = $this->reviewInput(readings: [$this->reading($room, '643')]);

        self::assertSame(FindingSeverity::Normal, (new EstimateCheck())->check($input)[0]->severity);
    }

    public function testASingleEstimateBelowTheThresholdIsOnlyAnEntry(): void
    {
        // Einer von fünf sind zwanzig Prozent — unter der Schwelle von fünfundzwanzig.
        $room = $this->reviewRoom('Wohnzimmer', 1);
        $readings = [
            $this->reading($room, '100', true),
            $this->reading($room, '100'),
            $this->reading($room, '100'),
            $this->reading($room, '100'),
            $this->reading($room, '100'),
        ];

        $finding = (new EstimateCheck())->check($this->reviewInput(readings: $readings))[0];

        self::assertSame(FindingSeverity::Info, $finding->severity);
        self::assertSame('20', $finding->params['%share%']);
        self::assertSame('1', $finding->params['%count%']);
        self::assertSame('5', $finding->params['%total%']);
    }

    public function testAboveTheThresholdItBecomesAFinding(): void
    {
        $room = $this->reviewRoom('Wohnzimmer', 1);
        $readings = [$this->reading($room, '100', true), $this->reading($room, '100')];

        $finding = (new EstimateCheck())->check($this->reviewInput(readings: $readings))[0];

        self::assertSame(FindingSeverity::Remarkable, $finding->severity);
        self::assertSame('50', $finding->params['%share%']);
    }

    public function testWithoutReadingsTheShareCannotBeDetermined(): void
    {
        self::assertSame(FindingSeverity::Notice, (new EstimateCheck())->check($this->reviewInput())[0]->severity);
    }

    public function testTheCaseFromTheOriginalDescriptionIsFound(): void
    {
        // 313 auf 643 sind plus 105 Prozent.
        $input = $this->reviewInput(consumption: Quantity::of('643'), previousConsumption: Quantity::of('313'));

        $finding = (new ConsumptionJumpCheck())->check($input)[0];

        self::assertSame(FindingSeverity::Remarkable, $finding->severity);
        self::assertSame('105', $finding->params['%percent%']);
        self::assertSame('313.000', $finding->expectedQuantity?->amount);
        self::assertSame('643.000', $finding->actualQuantity?->amount);
        self::assertSame('330.000', $finding->quantityDifference()?->amount);
    }

    public function testASmallChangeIsNoFinding(): void
    {
        $input = $this->reviewInput(consumption: Quantity::of('330'), previousConsumption: Quantity::of('313'));

        self::assertSame(FindingSeverity::Normal, (new ConsumptionJumpCheck())->check($input)[0]->severity);
    }

    public function testWithoutAPreviousValueThereIsNoJump(): void
    {
        $input = $this->reviewInput(consumption: Quantity::of('643'));

        self::assertSame(FindingSeverity::Notice, (new ConsumptionJumpCheck())->check($input)[0]->severity);
    }

    public function testAPreviousValueOfZeroGivesNoPercentage(): void
    {
        // „Plus unendlich" ist keine Auskunft.
        $input = $this->reviewInput(consumption: Quantity::of('643'), previousConsumption: Quantity::of('0'));

        self::assertSame(FindingSeverity::Notice, (new ConsumptionJumpCheck())->check($input)[0]->severity);
    }

    public function testACompleteDocumentMissesNothing(): void
    {
        self::assertSame(FindingSeverity::Normal, (new MissingFieldsCheck())->check($this->reviewInput($this->soundFields()))[0]->severity);
    }

    public function testAMissingRequiredFieldIsNamedByItsLabel(): void
    {
        $fields = $this->soundFields();
        unset($fields[BillingField::TotalCosts->value]);

        $finding = (new MissingFieldsCheck())->check($this->reviewInput($fields))[0];

        self::assertSame(FindingSeverity::Remarkable, $finding->severity);
        self::assertSame('1', $finding->params['%count%']);
        self::assertSame(['billing.field.total_costs'], $finding->labels);
    }

    public function testWithoutADocumentThereIsNothingToMiss(): void
    {
        self::assertSame(FindingSeverity::Notice, (new MissingFieldsCheck())->check($this->reviewInput())[0]->severity);
    }

    public function testASingleValuePerFieldIsNoContradiction(): void
    {
        self::assertSame(FindingSeverity::Normal, (new ContradictionCheck())->check($this->reviewInput($this->soundFields()))[0]->severity);
    }

    public function testTheSameFieldWithTwoValuesIsAContradiction(): void
    {
        $input = $this->reviewInput($this->soundFields());
        $values = $input->values;
        $values[BillingField::TotalCosts->value][] = $this->documentValue(BillingField::TotalCosts, '1012.40', 1);

        $finding = (new ContradictionCheck())->check($this->withValues($input, $values))[0];

        self::assertSame(FindingSeverity::Critical, $finding->severity);
        self::assertSame('1', $finding->params['%count%']);
        self::assertSame(['billing.field.total_costs'], $finding->labels);
    }

    public function testARepeatedFieldWithManyValuesIsNoContradiction(): void
    {
        // Eine Gerätenummer kommt achtmal vor und jedes Mal anders. Das ist die Bauart der
        // Abrechnung und kein Widerspruch.
        $input = $this->reviewInput($this->soundFields());
        $values = $input->values;
        $values[BillingField::DeviceNumber->value] = [
            $this->documentValue(BillingField::DeviceNumber, '11654649', 0),
            $this->documentValue(BillingField::DeviceNumber, '21956341', 1),
        ];

        self::assertSame(FindingSeverity::Normal, (new ContradictionCheck())->check($this->withValues($input, $values))[0]->severity);
    }

    public function testEveryRuleKeepsItsKey(): void
    {
        self::assertSame('estimates', (new EstimateCheck())->key());
        self::assertSame('consumption_jump', (new ConsumptionJumpCheck())->key());
        self::assertSame('missing_fields', (new MissingFieldsCheck())->key());
        self::assertSame('contradictions', (new ContradictionCheck())->key());
    }

    /**
     * @param array<string, list<BillingDocumentValue>> $values
     */
    private function withValues(ReviewInput $input, array $values): ReviewInput
    {
        return new ReviewInput(
            $input->period,
            $input->document,
            $values,
            $input->costs,
            $input->payments,
            $input->readings,
            $input->devices,
            $input->rooms,
            $input->chainDefects,
            $input->consumption,
            $input->previousConsumption,
            $input->thresholds,
        );
    }
}
