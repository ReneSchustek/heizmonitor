<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\TemperatureRange;
use PHPUnit\Framework\TestCase;

/**
 * Der Regelbereich eines Geräts.
 *
 * Ein Wert außerhalb wird abgelehnt, nicht gerundet. Wer 30 Grad an ein Thermostat
 * schickt, das bis 28 geht, hat sich vertan — stillschweigend 28 daraus zu machen, stellt
 * etwas ein, das niemand wollte.
 */
final class TemperatureRangeTest extends TestCase
{
    public function testItAcceptsWhatTheDeviceCanDo(): void
    {
        $range = new TemperatureRange(8.0, 28.0, 0.5);

        self::assertTrue($range->accepts(8.0));
        self::assertTrue($range->accepts(21.5));
        self::assertTrue($range->accepts(28.0));
    }

    public function testItRefusesWhatIsOutside(): void
    {
        $range = new TemperatureRange(8.0, 28.0, 0.5);

        self::assertFalse($range->contains(7.5));
        self::assertFalse($range->contains(28.5));
        self::assertFalse($range->accepts(30.0));
    }

    public function testItRefusesWhatFallsBetweenTheSteps(): void
    {
        $range = new TemperatureRange(8.0, 28.0, 0.5);

        // Halbe Grad ja, Zehntel nein: Was das Gerät nicht annimmt, wird nicht gesendet.
        self::assertTrue($range->matchesStep(21.5));
        self::assertFalse($range->matchesStep(21.3));
        self::assertFalse($range->accepts(21.3));
    }

    public function testWithoutAStepEveryValueInTheRangeFits(): void
    {
        // Ein Gerät, das keine Schrittweite nennt, regelt stufenlos — dann ist jeder Wert
        // im Bereich zulässig.
        $range = new TemperatureRange(5.0, 30.0, 0.0);

        self::assertTrue($range->matchesStep(21.37));
        self::assertTrue($range->accepts(21.37));
        self::assertFalse($range->accepts(31.0));
    }

    public function testTinyRoundingDifferencesAreStillOnTheStep(): void
    {
        $range = new TemperatureRange(8.0, 28.0, 0.1);

        // 0,1 lässt sich binär nicht genau darstellen; ein Vergleich ohne Toleranz
        // lehnte hier gültige Werte ab.
        self::assertTrue($range->matchesStep(20.3));
        self::assertTrue($range->accepts(20.3));
    }
}
