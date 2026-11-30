<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\ChartResolution;
use PHPUnit\Framework\TestCase;

/**
 * Wie fein ein Verlauf gezeichnet wird — und wann er unterbrochen ist.
 */
final class ChartResolutionTest extends TestCase
{
    public function testTheResolutionFollowsThePeriod(): void
    {
        self::assertSame(ChartResolution::Raw, ChartResolution::forSeconds(86400));
        self::assertSame(ChartResolution::Hourly, ChartResolution::forSeconds(3 * 86400));
        self::assertSame(ChartResolution::Daily, ChartResolution::forSeconds(30 * 86400));
    }

    public function testAFastSeriesKeepsTheThresholdOfItsResolution(): void
    {
        // Alle fünf Minuten ein Wert: Die halbe Stunde der Rohauflösung bleibt die Schwelle.
        self::assertSame(1800, ChartResolution::Raw->gapSecondsFor($this->everySeconds(300, 20)));
    }

    public function testASlowSeriesGetsItsOwnThreshold(): void
    {
        // Eine Steckdose meldet stündlich. An der halben Stunde gemessen wäre jeder ihrer
        // Punkte ein eigener Abschnitt — und ein Abschnitt aus einem Punkt zeichnet nichts.
        self::assertSame(7200, ChartResolution::Raw->gapSecondsFor($this->everySeconds(3600, 24)));
    }

    public function testASingleOutageDoesNotMoveTheThreshold(): void
    {
        // Gerechnet wird über den mittleren Abstand: Ein einzelner Ausfall verschöbe den
        // Durchschnitt und machte aus der Lücke, die er ist, eine zulässige Pause.
        $moments = $this->everySeconds(3600, 12);
        $moments[] = $moments[11] + 5 * 86400;

        self::assertSame(7200, ChartResolution::Raw->gapSecondsFor($moments));
    }

    public function testASeriesWithOneValueHasNoTactOfItsOwn(): void
    {
        self::assertSame(1800, ChartResolution::Raw->gapSecondsFor([1_767_225_600]));
        self::assertSame(1800, ChartResolution::Raw->gapSecondsFor([]));
    }

    /**
     * @return list<int>
     */
    private function everySeconds(int $step, int $count): array
    {
        $moments = [];

        for ($index = 0; $index < $count; ++$index) {
            $moments[] = 1_767_225_600 + $index * $step;
        }

        return $moments;
    }
}
