<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Simulation;

use App\Service\Simulation\SimulationProcedure;
use App\ValueObject\SimulationEstimate;
use App\ValueObject\SimulationModel;
use App\ValueObject\SimulationPoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Das Verfahren hinter der Simulation.
 *
 * Die Reihe ist von Hand nachrechenbar gewählt. An dieser Zahl hängt ein Satz, den
 * jemand als „ein Grad weniger spart uns dreißig Stunden" weitererzählt; wer sie nicht auf
 * einem Blatt Papier nachvollziehen kann, kann sie auch nicht widerlegen.
 *
 * Die Ablehnungen sind so wichtig wie die Rechnung. Eine Faustformel bei zu dünner
 * Datenlage sähe aus wie eine Messung und wäre eine Erfindung.
 */
#[CoversClass(SimulationProcedure::class)]
#[CoversClass(SimulationModel::class)]
#[CoversClass(SimulationPoint::class)]
#[CoversClass(SimulationEstimate::class)]
final class SimulationProcedureTest extends TestCase
{
    /** Ein Tag mit zehn Heizgradtagen — dann sind Heizminuten je Heizgradtag glatt. */
    private const float DEGREE_DAYS = 10.0;

    public function testAStraightSeriesGivesTheSlopeOneCanCheckByHand(): void
    {
        // Drei Sollwerte, drei Raten: 30, 45 und 60 Minuten je Heizgradtag. Von 20 auf 22
        // Grad sind es 30 Minuten mehr — also 15 je Kelvin.
        $model = $this->procedure()->modelFrom($this->series([[20.0, 30.0], [21.0, 45.0], [22.0, 60.0]]), 3, 1.0);

        self::assertTrue($model->isAvailable());
        self::assertEqualsWithDelta(15.0, $model->slope, 0.0001);
        self::assertEqualsWithDelta(-270.0, $model->intercept, 0.0001);
        self::assertEqualsWithDelta(45.0, $model->minutesPerDegreeDayAt(21.0), 0.0001);
    }

    public function testAStraightSeriesHasNoDeviation(): void
    {
        $model = $this->procedure()->modelFrom($this->series([[20.0, 30.0], [21.0, 45.0], [22.0, 60.0]]), 3, 1.0);

        // Alle drei Tage liegen genau auf der Geraden — die Bandbreite ist null.
        self::assertEqualsWithDelta(0.0, $model->deviation, 0.0001);
        self::assertEqualsWithDelta(0.0, $model->estimateFor(21.0, 100.0)->band, 0.0001);
    }

    public function testTheEstimateTurnsRatesIntoHours(): void
    {
        $model = $this->procedure()->modelFrom($this->series([[20.0, 30.0], [21.0, 45.0], [22.0, 60.0]]), 3, 1.0);

        // 45 Minuten je Heizgradtag über 120 Heizgradtage sind 5400 Minuten — 90 Stunden.
        self::assertEqualsWithDelta(90.0, $model->estimateFor(21.0, 120.0)->hours, 0.0001);
    }

    public function testOneDegreeLessIsWorthTheSlope(): void
    {
        $model = $this->procedure()->modelFrom($this->series([[20.0, 30.0], [21.0, 45.0], [22.0, 60.0]]), 3, 1.0);

        // 15 Minuten je Heizgradtag weniger, über 120 Heizgradtage: 1800 Minuten — 30 Stunden.
        $saved = $model->estimateFor(21.0, 120.0)->hours - $model->estimateFor(20.0, 120.0)->hours;

        self::assertEqualsWithDelta(30.0, $saved, 0.0001);
    }

    public function testAScatteredSeriesWidensTheBand(): void
    {
        // Die Raten liegen nicht auf einer Geraden: Beim mittleren Sollwert fällt die Rate um
        // zehn Minuten je Heizgradtag unter die Ausgleichsgerade.
        $model = $this->procedure()->modelFrom(
            $this->series([[20.0, 40.0], [21.0, 35.0], [22.0, 60.0]]),
            3,
            1.0,
        );

        self::assertGreaterThan(0.0, $model->deviation);
        self::assertGreaterThan(0.0, $model->estimateFor(21.0, 100.0)->band);
    }

    public function testTheEstimateNeverFallsBelowZero(): void
    {
        $model = $this->procedure()->modelFrom($this->series([[20.0, 30.0], [21.0, 45.0], [22.0, 60.0]]), 3, 1.0);

        // Die Gerade läuft bei 16 Grad ins Negative. Eine negative Heizdauer gibt es nicht.
        self::assertSame(0.0, $model->minutesPerDegreeDayAt(16.0));
        self::assertSame(0.0, $model->estimateFor(16.0, 120.0)->hours);
    }

    public function testTooFewPointsAreRefusedWithTheirReason(): void
    {
        $model = $this->procedure()->modelFrom($this->series([[20.0, 30.0], [22.0, 60.0]]), 3, 1.0);

        self::assertFalse($model->isAvailable());
        self::assertSame('simulation.refused.too_few_points', $model->refusal);
        // Die Punkte, die es gab, bleiben am Modell — die Anzeige sagt damit, wie weit es fehlt.
        self::assertSame(2, $model->count());
    }

    public function testASeriesWithoutSpreadIsRefused(): void
    {
        // Wer immer 21 Grad eingestellt hatte, liefert keine Grundlage für 20 Grad.
        $points = [];

        foreach (range(1, 30) as $day) {
            $points[] = new SimulationPoint($this->day($day), 21.0, self::DEGREE_DAYS, 1800);
        }

        $model = $this->procedure()->modelFrom($points, 30, 1.0);

        self::assertFalse($model->isAvailable());
        self::assertSame('simulation.refused.too_little_spread', $model->refusal);
    }

    public function testASpreadJustBelowTheMinimumIsRefused(): void
    {
        $model = $this->procedure()->modelFrom($this->series([[20.0, 30.0], [20.9, 45.0], [20.5, 40.0]]), 3, 1.0);

        self::assertSame('simulation.refused.too_little_spread', $model->refusal);
    }

    public function testDaysWithoutHeatingDemandAreDropped(): void
    {
        // Ein Tag ohne Heizgradtage und einer ohne Heizdauer sagen nichts über den
        // Zusammenhang aus — und geteilt würde durch null.
        $points = [
            new SimulationPoint($this->day(1), 20.0, self::DEGREE_DAYS, 300 * 60),
            new SimulationPoint($this->day(2), 21.0, 0.0, 450 * 60),
            new SimulationPoint($this->day(3), 22.0, self::DEGREE_DAYS, 0),
            new SimulationPoint($this->day(4), 22.0, self::DEGREE_DAYS, 600 * 60),
        ];

        $model = $this->procedure()->modelFrom($points, 2, 1.0);

        self::assertTrue($model->isAvailable());
        self::assertSame(2, $model->count());
    }

    public function testASingleUsableDayIsRefusedEvenWithoutAMinimumSpread(): void
    {
        // Ohne Abstand zwischen den Sollwerten hat die Gerade keine Steigung — und die
        // Rechnung teilte durch null. Eine auf null gestellte Mindeststreuung darf das nicht
        // auslösen können.
        $model = $this->procedure()->modelFrom(
            [new SimulationPoint($this->day(1), 20.0, self::DEGREE_DAYS, 300 * 60)],
            1,
            0.0,
        );

        self::assertSame('simulation.refused.too_little_spread', $model->refusal);
    }

    public function testTheObservedRangeIsKnown(): void
    {
        $model = $this->procedure()->modelFrom($this->series([[20.0, 30.0], [21.0, 45.0], [22.0, 60.0]]), 3, 1.0);

        self::assertSame(20.0, $model->lowestTarget());
        self::assertSame(22.0, $model->highestTarget());
        self::assertTrue($model->covers(21.0));
        self::assertFalse($model->covers(19.0));
        self::assertEqualsWithDelta(2.0, $model->spread, 0.0001);
    }

    public function testARefusedModelCoversNothing(): void
    {
        // Ohne Punkte gibt es keine Spanne. Die Anzeige darf trotzdem fragen, ohne dass es
        // knallt.
        $model = SimulationModel::refused('simulation.refused.too_few_points');

        self::assertFalse($model->covers(21.0));
        self::assertSame(0.0, $model->lowestTarget());
        self::assertSame(0.0, $model->highestTarget());
    }

    public function testAnEstimateNeverReachesBelowZeroWithItsBand(): void
    {
        $estimate = new SimulationEstimate(10.0, 25.0);

        // Zehn Stunden minus fünfundzwanzig wären minus fünfzehn Stunden geheizt.
        self::assertSame(0.0, $estimate->lowest());
        self::assertSame(35.0, $estimate->highest());
    }

    /**
     * Eine Reihe aus Sollwert und Rate in Minuten je Heizgradtag.
     *
     * Als Paare und nicht als Feld mit Sollwerten als Schlüssel: PHP macht aus dem
     * Schlüssel 20,9 eine 20, und zwei Sollwerte fielen zu einem zusammen.
     *
     * @param list<array{float, float}> $rates
     *
     * @return list<SimulationPoint>
     */
    private function series(array $rates): array
    {
        $points = [];
        $day = 1;

        foreach ($rates as [$target, $rate]) {
            $points[] = new SimulationPoint(
                $this->day($day++),
                $target,
                self::DEGREE_DAYS,
                (int) round($rate * self::DEGREE_DAYS * 60),
            );
        }

        return $points;
    }

    private function day(int $offset): \DateTimeImmutable
    {
        return new \DateTimeImmutable(\sprintf('2026-01-%02d', $offset));
    }

    private function procedure(): SimulationProcedure
    {
        return new SimulationProcedure();
    }
}
