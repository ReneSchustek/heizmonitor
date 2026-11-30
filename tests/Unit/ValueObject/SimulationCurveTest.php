<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Service\Simulation\SimulationProcedure;
use App\ValueObject\SimulationCurve;
use App\ValueObject\SimulationDot;
use App\ValueObject\SimulationModel;
use App\ValueObject\SimulationPoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Zeichnung der Stützpunkte.
 *
 * Das Bild ist die Offenlegung des Verfahrens. Wer sieht, wie weit die Tage um die
 * Gerade streuen, sieht, wie belastbar die Steigung ist — besser als jede Zahl es sagen
 * könnte.
 *
 * Gerechnet wird hier und nicht in der Vorlage. Sonst rechnete die Zeichnung anders als
 * die Tabelle daneben.
 */
#[CoversClass(SimulationCurve::class)]
#[CoversClass(SimulationDot::class)]
final class SimulationCurveTest extends TestCase
{
    public function testEveryDayBecomesADotInsideTheRaster(): void
    {
        $curve = SimulationCurve::of($this->model());

        self::assertInstanceOf(SimulationCurve::class, $curve);
        self::assertCount(3, $curve->dots);

        foreach ($curve->dots as $dot) {
            self::assertGreaterThanOrEqual(0.0, $dot->x);
            self::assertLessThanOrEqual(100.0, $dot->x);
            self::assertGreaterThanOrEqual(0.0, $dot->y);
            self::assertLessThanOrEqual(60.0, $dot->y);
        }
    }

    public function testAHigherRateSitsHigherInThePicture(): void
    {
        $curve = SimulationCurve::of($this->model());

        self::assertInstanceOf(SimulationCurve::class, $curve);
        // Oben ist viel: Der größere Wert hat den kleineren y-Wert.
        self::assertLessThan($curve->dots[0]->y, $curve->dots[2]->y);
        // Später ist weiter rechts — hier: der höhere Sollwert.
        self::assertGreaterThan($curve->dots[0]->x, $curve->dots[2]->x);
    }

    public function testTheLineRunsFromEdgeToEdgeAlongTheModel(): void
    {
        $curve = SimulationCurve::of($this->model());

        self::assertInstanceOf(SimulationCurve::class, $curve);
        self::assertSame(2.0, $curve->lineStartX());
        self::assertSame(98.0, $curve->lineEndX());
        // Die Gerade steigt: rechts ist sie oben, also beim kleineren y.
        self::assertLessThan($curve->lineStartY, $curve->lineEndY);
        self::assertSame(20.0, $curve->lowestTarget);
        self::assertSame(22.0, $curve->highestTarget);
    }

    public function testTheDotsCarryTheirDayAndTheirRate(): void
    {
        $curve = SimulationCurve::of($this->model());

        self::assertInstanceOf(SimulationCurve::class, $curve);
        self::assertSame('2026-01-01', $curve->dots[0]->day->format('Y-m-d'));
        self::assertEqualsWithDelta(30.0, $curve->dots[0]->rate, 0.0001);
        self::assertSame(20.0, $curve->dots[0]->target);
    }

    public function testASeriesWithoutAnyRangeSitsInTheMiddle(): void
    {
        // Gleiche Rate bei verschiedenen Sollwerten: Die senkrechte Achse hat keine
        // Spannweite — geteilt würde sonst durch null.
        $curve = SimulationCurve::of($this->modelOf([[20.0, 40.0], [22.0, 40.0]]));

        self::assertInstanceOf(SimulationCurve::class, $curve);
        self::assertSame($curve->dots[0]->y, $curve->dots[1]->y);
        self::assertSame($curve->lineStartY, $curve->lineEndY);
    }

    public function testARefusedModelHasNoDrawing(): void
    {
        self::assertNull(SimulationCurve::of(SimulationModel::refused('simulation.refused.too_few_points')));
    }

    private function model(): SimulationModel
    {
        return $this->modelOf([[20.0, 30.0], [21.0, 45.0], [22.0, 60.0]]);
    }

    /**
     * @param list<array{float, float}> $rates Sollwert und Minuten je Heizgradtag
     */
    private function modelOf(array $rates): SimulationModel
    {
        $points = [];
        $day = 1;

        foreach ($rates as [$target, $rate]) {
            $points[] = new SimulationPoint(
                new \DateTimeImmutable(\sprintf('2026-01-%02d', $day++)),
                $target,
                10.0,
                (int) round($rate * 10 * 60),
            );
        }

        return (new SimulationProcedure())->modelFrom($points, \count($points), 1.0);
    }
}
