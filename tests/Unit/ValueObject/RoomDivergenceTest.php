<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ComparisonRefusal;
use App\Enum\DivergenceVerdict;
use App\ValueObject\ConsumptionCell;
use App\ValueObject\HeatingActivity;
use App\ValueObject\Quantity;
use App\ValueObject\RoomDivergence;
use PHPUnit\Framework\TestCase;

/**
 * Eigene Messung und fremde Abrechnung nebeneinander.
 *
 * Das Leitbeispiel: Heizaktivität +8 %, abgerechneter
 * Verbrauch +105 %. Beide Reihen werden gegenübergestellt und nie ineinander umgerechnet.
 */
final class RoomDivergenceTest extends TestCase
{
    public function testTheExampleFromTheOriginalDescription(): void
    {
        // Heizaktivität +8 %, abgerechneter Verbrauch +105 %.
        $divergence = $this->divergence(
            activityHours: [400.0, 432.0],
            consumption: ['313', '641.65'],
        );

        self::assertEqualsWithDelta(8.0, (float) $divergence->activityChange()->percent(), 0.01);
        self::assertEqualsWithDelta(105.0, (float) $divergence->consumptionChange()->percent(), 0.01);
        // Der Abstand steht in Prozentpunkten und trägt weder Stunden noch Einheiten.
        self::assertEqualsWithDelta(97.0, (float) $divergence->divergence(), 0.01);
    }

    public function testEachSeriesIsComparedWithItselfAndNeverWithTheOther(): void
    {
        // Die Stunden gehen nur in die Stundenrate ein, die Einheiten nur in die
        // Einheitenrate. Wer beide verrechnete, bekäme eine Zahl ohne Bedeutung.
        $divergence = $this->divergence(activityHours: [100.0, 200.0], consumption: ['50', '50']);

        self::assertSame(100.0, $divergence->activityChange()->percent());
        self::assertSame(0.0, $divergence->consumptionChange()->percent());
        self::assertSame(-100.0, $divergence->divergence());
    }

    public function testWithoutBothRatesThereIsNoDistance(): void
    {
        $divergence = new RoomDivergence(
            $this->activity(432.0),
            null,
            $this->cell('641.65'),
            null,
            ComparisonRefusal::NoPreviousPeriod,
            null,
        );

        self::assertNull($divergence->divergence());
        self::assertFalse($divergence->isComparable());
        self::assertSame(ComparisonRefusal::NoPreviousPeriod, $divergence->refusal);
    }

    public function testAZeroBeforeGivesNoRate(): void
    {
        // „Plus unendlich" ist keine Auskunft, und ohne Rate gibt es keinen Abstand.
        $divergence = $this->divergence(activityHours: [0.0, 432.0], consumption: ['313', '641.65']);

        self::assertNull($divergence->activityChange()->percent());
        self::assertNull($divergence->divergence());
    }

    public function testAnEstimateAnywhereMarksTheComparison(): void
    {
        $divergence = $this->divergence(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], estimatedNow: true);
        self::assertTrue($divergence->isEstimated());

        $earlier = $this->divergence(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], estimatedBefore: true);
        self::assertTrue($earlier->isEstimated());

        self::assertFalse($this->divergence(activityHours: [400.0, 432.0], consumption: ['313', '641.65'])->isEstimated());
    }

    public function testADeviceChangeInEitherPeriodIsNamed(): void
    {
        $divergence = $this->divergence(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], changedBefore: true);

        self::assertTrue($divergence->hasDeviceChange());
    }

    public function testNotablyDifferentPeriodLengthsAreNamed(): void
    {
        // Eine harmlose Erklärung, die dann danebengehört: zwei Monate Unterschied.
        $divergence = $this->divergence(activityHours: [400.0, 432.0], consumption: ['313', '641.65'], shortenBefore: true);

        self::assertSame(306, $divergence->previousConsumption?->days());
        self::assertTrue($divergence->lengthsDiffer());
    }

    public function testALeapDayIsNoDifference(): void
    {
        // 366 gegen 365 Tage. Ohne Toleranz stünde der Hinweis an fast jedem Vergleich, und
        // nach dem dritten Mal liest ihn niemand mehr.
        $divergence = $this->divergence(activityHours: [400.0, 432.0], consumption: ['313', '641.65']);

        self::assertSame(366, $divergence->previousConsumption?->days());
        self::assertSame(365, $divergence->consumption?->days());
        self::assertFalse($divergence->lengthsDiffer());
    }

    public function testTheActivityKnowsItsCoverageAndShare(): void
    {
        $activity = new HeatingActivity($this->room(), $this->period(0), 432 * 3600, 62.5, 354, ['v1']);

        self::assertSame(432.0, $activity->hours());
        self::assertEqualsWithDelta(0.97, $activity->coverage(), 0.01);
        self::assertEqualsWithDelta(0.049, $activity->share(), 0.001);
        self::assertFalse($activity->isEmpty());
        self::assertFalse($activity->isMixed());
    }

    public function testAnActivityFromTwoAlgorithmsIsMarked(): void
    {
        // Ändert sich die Erkennung, ist ein alter Vergleich nach altem Verfahren
        // entstanden — und das muss ihm anzusehen sein.
        $activity = new HeatingActivity($this->room(), $this->period(0), 3600, null, 10, ['v1', 'v2']);

        self::assertTrue($activity->isMixed());
    }

    public function testAnActivityWithoutDataIsEmpty(): void
    {
        $activity = new HeatingActivity($this->room(), $this->period(0));

        self::assertTrue($activity->isEmpty());
        self::assertSame(0.0, $activity->coverage());
        self::assertSame(0.0, $activity->share());
    }

    public function testTheVerdictScaleKeepsItsTones(): void
    {
        // Unauffällig bekommt keinen grünen Haken: Der Vergleich bestätigt nichts, er
        // widerspricht nur nicht.
        self::assertSame('notice', DivergenceVerdict::Unremarkable->tone());
        self::assertSame('notice notice--warn', DivergenceVerdict::Noticeable->tone());
        self::assertSame('notice notice--error', DivergenceVerdict::Pronounced->tone());

        foreach (DivergenceVerdict::cases() as $verdict) {
            self::assertStringEndsWith('_text', $verdict->explanation());
        }
    }

    /**
     * @param array{float, float}   $activityHours Vorperiode, laufende Periode
     * @param array{string, string} $consumption   Vorperiode, laufende Periode
     */
    private function divergence(
        array $activityHours,
        array $consumption,
        bool $estimatedNow = false,
        bool $estimatedBefore = false,
        bool $changedBefore = false,
        bool $shortenBefore = false,
    ): RoomDivergence {
        return new RoomDivergence(
            $this->activity($activityHours[1], 1),
            $this->activity($activityHours[0], 0),
            $this->cell($consumption[1], 1, $estimatedNow),
            $this->cell($consumption[0], 0, $estimatedBefore, $changedBefore, $shortenBefore),
            null,
            DivergenceVerdict::Pronounced,
        );
    }

    private function activity(float $hours, int $index = 0): HeatingActivity
    {
        return new HeatingActivity($this->room(), $this->period($index), (int) round($hours * 3600), 60.0, 360, ['v1']);
    }

    private function cell(string $total, int $index = 0, bool $estimated = false, bool $changed = false, bool $shorten = false): ConsumptionCell
    {
        $period = $this->period($index, $shorten);
        $quantity = Quantity::of($total);

        return new ConsumptionCell($period, $quantity, $quantity->scaledTo(max($period->days(), 1), 30), [], $estimated, $changed);
    }

    private function period(int $index, bool $shorten = false): BillingPeriod
    {
        $start = (new \DateTimeImmutable('2023-12-01'))->modify(\sprintf('+%d years', $index));
        $end = $start->modify('+1 year')->modify('-1 day');

        return new BillingPeriod(
            $this->unit(),
            \sprintf('Abrechnung %d/%d', 2023 + $index, 2024 + $index),
            $start,
            $shorten ? $end->modify('-60 days') : $end,
        );
    }

    private function room(): Room
    {
        static $room = null;

        return $room ??= new Room($this->unit(), 'Wohnzimmer');
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
