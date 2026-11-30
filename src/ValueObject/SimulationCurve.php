<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Die Stützpunkte eines Raums mit ihrer Ausgleichsgeraden, als Zeichnung.
 *
 * Das Bild ist die Offenlegung des Verfahrens. Wer sieht, wie weit die Punkte um die
 * Gerade streuen, sieht, wie belastbar die Steigung ist — besser als jede Zahl es sagen
 * könnte. Eine Wolke ohne erkennbare Neigung ist eine Warnung, auch für den, der die
 * Rechnung dahinter nicht kennt.
 *
 * Die Punkte kommen gerechnet in die Vorlage. Sonst rechnete die Zeichnung anders als
 * die Tabelle daneben.
 */
final readonly class SimulationCurve
{
    /**
     * Das Zeichenraster ist hundert breit und sechzig hoch, wie bei den übrigen Diagrammen.
     * Die Maße lassen links und rechts je 2, oben und unten je 4 Einheiten Rand für die Punkte.
     */
    private const float LEFT = 2.0;
    private const float WIDTH = 96.0;
    private const float TOP = 4.0;
    private const float HEIGHT = 52.0;

    /**
     * @param list<SimulationDot> $dots
     */
    private function __construct(
        public array $dots,
        public float $lineStartY,
        public float $lineEndY,
        public float $lowestTarget,
        public float $highestTarget,
        public float $lowestRate,
        public float $highestRate,
    ) {
    }

    public function lineStartX(): float
    {
        return self::LEFT;
    }

    public function lineEndX(): float
    {
        return self::LEFT + self::WIDTH;
    }

    /**
     * Die Zeichnung eines Modells — oder nichts, wenn es keines gibt.
     */
    public static function of(SimulationModel $model): ?self
    {
        $points = $model->points;

        if (!$model->isAvailable() || [] === $points) {
            return null;
        }

        $lowestTarget = $model->lowestTarget();
        $highestTarget = $model->highestTarget();
        $rates = array_map(static fn (SimulationPoint $point): float => $point->minutesPerDegreeDay(), $points);
        $edges = [$model->minutesPerDegreeDayAt($lowestTarget), $model->minutesPerDegreeDayAt($highestTarget)];
        $lowestRate = min(min($rates), min($edges));
        $highestRate = max(max($rates), max($edges));

        $dots = [];

        foreach ($points as $index => $point) {
            $dots[] = new SimulationDot(
                self::LEFT + self::scale($point->target, $lowestTarget, $highestTarget, self::WIDTH),
                self::baseline() - self::scale($rates[$index], $lowestRate, $highestRate, self::HEIGHT),
                $point->target,
                $rates[$index],
                $point->day,
            );
        }

        return new self(
            $dots,
            self::baseline() - self::scale($edges[0], $lowestRate, $highestRate, self::HEIGHT),
            self::baseline() - self::scale($edges[1], $lowestRate, $highestRate, self::HEIGHT),
            $lowestTarget,
            $highestTarget,
            $lowestRate,
            $highestRate,
        );
    }

    private static function baseline(): float
    {
        return self::TOP + self::HEIGHT;
    }

    /**
     * Ein Wert im Raster. Fallen alle Werte zusammen, liegt die Reihe in der Mitte — geteilt
     * würde sonst durch null.
     */
    private static function scale(float $value, float $lowest, float $highest, float $span): float
    {
        $range = $highest - $lowest;

        return round($range <= 0.0 ? $span / 2 : ($value - $lowest) / $range * $span, 2);
    }
}
