<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Service\Simulation\SimulationProcedure;
use App\ValueObject\Money;
use App\ValueObject\SimulationCostEstimate;
use App\ValueObject\SimulationEstimate;
use App\ValueObject\SimulationModel;
use App\ValueObject\SimulationPoint;
use App\ValueObject\SimulationRequest;
use App\ValueObject\SimulationResult;
use App\ValueObject\SimulationRoomResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Das Ergebnis einer Simulation, zusammengesetzt aus Räumen.
 *
 * Teilergebnisse sind Teilergebnisse. Reicht die Datenlage für einen von zwei Räumen,
 * steht eine Schätzung da und eine Erklärung — und nicht eine Summe, die so tut, als wäre
 * sie vollständig.
 *
 * Ein Raum ohne Modell zählt nirgends mit. Seine Null wäre sonst eine behauptete Null.
 */
#[CoversClass(SimulationResult::class)]
#[CoversClass(SimulationRoomResult::class)]
#[CoversClass(SimulationCostEstimate::class)]
#[CoversClass(SimulationRequest::class)]
#[CoversClass(SimulationEstimate::class)]
final class SimulationResultTest extends TestCase
{
    public function testOnlyRoomsWithAModelAreCountedIn(): void
    {
        $result = $this->resultOf([$this->available('Wohnzimmer'), $this->refused('Kammer')]);

        self::assertCount(1, $result->available());
        self::assertCount(1, $result->withoutModel());
        self::assertFalse($result->isEmpty());
        // 60 Minuten je Heizgradtag über 120 Heizgradtage: 120 Stunden.
        self::assertEqualsWithDelta(120.0, $result->total(false)->hours, 0.0001);
        self::assertEqualsWithDelta(60.0, $result->total(true)->hours, 0.0001);
        self::assertEqualsWithDelta(-60.0, $result->changeHours(), 0.0001);
        self::assertEqualsWithDelta(-50.0, $result->changePercent(), 0.0001);
        self::assertTrue($result->savesTime());
    }

    public function testARefusedRoomHasNoHoursAndNoPercentage(): void
    {
        $room = $this->refused('Kammer');

        self::assertFalse($room->isAvailable());
        self::assertSame(0.0, $room->estimate(false)->hours);
        self::assertSame(0.0, $room->estimate(true)->hours);
        self::assertSame(0.0, $room->changeHours());
        self::assertNull($room->changePercent());
        self::assertFalse($room->isCovered(21.0));
        self::assertNull($room->curve);
    }

    public function testWithoutAnyRoomThereIsNothingToShow(): void
    {
        $result = $this->resultOf([$this->refused('Kammer')]);

        self::assertTrue($result->isEmpty());
        self::assertSame(0.0, $result->changeHours());
        self::assertNull($result->changePercent());
        self::assertFalse($result->savesTime());
    }

    public function testARefusedResultNamesItsReasonAndShowsNothing(): void
    {
        $result = SimulationResult::refused(
            $this->request(),
            'simulation.refused.no_outside_temperature',
            SimulationCostEstimate::refused('simulation.cost.refused.no_estimate'),
        );

        self::assertFalse($result->isAvailable());
        self::assertSame('simulation.refused.no_outside_temperature', $result->refusal);
        self::assertTrue($result->isEmpty());
        self::assertSame(0.0, $result->degreeDays);
        self::assertFalse($result->assumedFromLastYear);
    }

    public function testTheAmountJoinsTheResultWithoutChangingIt(): void
    {
        $result = $this->resultOf([$this->available('Wohnzimmer')]);
        $costs = SimulationCostEstimate::of(
            $this->period(),
            Money::of('450.00', 'EUR'),
            225.0,
            Money::of('0.00', 'EUR'),
            Money::of('80.00', 'EUR'),
            true,
        );

        $withCosts = $result->withCosts($costs);

        self::assertTrue($withCosts->costs->isAvailable());
        self::assertSame($result->degreeDays, $withCosts->degreeDays);
        self::assertSame($result->assumedMean, $withCosts->assumedMean);
        self::assertCount(1, $withCosts->available());
        // Die Spanne schließt die Null ein — dann ist „womöglich nichts" die Auskunft.
        self::assertTrue($withCosts->costs->includesNothing());
        self::assertSame('simulation.cost.saved', $withCosts->costs->directionLabel());
    }

    public function testAWarmerTargetIsNamedAsAdditionalCosts(): void
    {
        $costs = SimulationCostEstimate::of(
            $this->period(),
            Money::of('450.00', 'EUR'),
            225.0,
            Money::of('40.00', 'EUR'),
            Money::of('90.00', 'EUR'),
            false,
        );

        self::assertSame('simulation.cost.added', $costs->directionLabel());
        self::assertFalse($costs->includesNothing());
    }

    public function testARefusedAmountCarriesOnlyItsReason(): void
    {
        $costs = SimulationCostEstimate::refused('simulation.cost.refused.no_closed_period');

        self::assertFalse($costs->isAvailable());
        self::assertNull($costs->basis);
        self::assertNull($costs->lower);
        self::assertFalse($costs->includesNothing());
    }

    public function testTheRequestKnowsItsLengthAndItsPreviousYear(): void
    {
        $request = new SimulationRequest([], 20.0, new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-31'));

        self::assertSame(30, $request->days());
        self::assertSame('2025-01-01', $request->lastYear()->from->format('Y-m-d'));
        self::assertSame('2025-01-31', $request->lastYear()->until->format('Y-m-d'));
    }

    public function testAPeriodShorterThanADayStillCountsAsOne(): void
    {
        // Sonst stünde dort „null Tage" — und jede Schätzung darüber wäre null.
        $request = new SimulationRequest([], 20.0, new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-01'));

        self::assertSame(1, $request->days());
    }

    /**
     * @param list<SimulationRoomResult> $rooms
     */
    private function resultOf(array $rooms): SimulationResult
    {
        return SimulationResult::of(
            $this->request(),
            $rooms,
            SimulationCostEstimate::refused('simulation.cost.refused.no_estimate'),
            10.0,
            120.0,
            false,
        );
    }

    private function request(): SimulationRequest
    {
        return new SimulationRequest([], 20.0, new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-31'), 10.0);
    }

    /**
     * Ein Raum mit Modell: 30 Minuten je Heizgradtag bei 20 Grad, 60 bei 22.
     */
    private function available(string $name): SimulationRoomResult
    {
        $model = $this->model();

        return SimulationRoomResult::of($this->room($name), $model, 22.0, $model->estimateFor(22.0, 120.0), $model->estimateFor(20.0, 120.0));
    }

    private function refused(string $name): SimulationRoomResult
    {
        return SimulationRoomResult::refused($this->room($name), SimulationModel::refused('simulation.refused.too_few_points'));
    }

    private function model(): SimulationModel
    {
        $points = [
            new SimulationPoint(new \DateTimeImmutable('2026-01-01'), 20.0, 10.0, 30 * 10 * 60),
            new SimulationPoint(new \DateTimeImmutable('2026-01-02'), 22.0, 10.0, 60 * 10 * 60),
        ];

        return (new SimulationProcedure())->modelFrom($points, 2, 1.0);
    }

    private function room(string $name): Room
    {
        return new Room($this->unit(), $name);
    }

    private function unit(): Unit
    {
        return new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01')), 'Wohnung');
    }

    private function period(): BillingPeriod
    {
        return new BillingPeriod(
            $this->unit(),
            'Abrechnung',
            new \DateTimeImmutable('2025-01-01'),
            new \DateTimeImmutable('2025-12-31'),
        );
    }
}
