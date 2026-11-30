<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\SimulationPoint;
use PHPUnit\Framework\TestCase;

/**
 * Ein Tag als Stützpunkt der Simulation.
 */
final class SimulationPointTest extends TestCase
{
    public function testTheRateIsMinutesPerDegreeDay(): void
    {
        // 180 Minuten an einem Tag mit 12 Heizgradtagen.
        $point = new SimulationPoint(new \DateTimeImmutable('2026-01-10'), 21.0, 12.0, 180 * 60);

        self::assertSame(15.0, $point->minutesPerDegreeDay());
    }

    public function testADayAboveTheHeatingLimitHasNoRate(): void
    {
        // Eine Null oder ein Unendlich an dieser Stelle ginge als Stützpunkt in die Kurve ein.
        $this->expectException(\LogicException::class);

        (new SimulationPoint(new \DateTimeImmutable('2026-06-10'), 21.0, 0.0, 600))->minutesPerDegreeDay();
    }
}
