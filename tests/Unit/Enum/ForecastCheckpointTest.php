<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\ForecastCheckpoint;
use App\Enum\ForecastConfidence;
use PHPUnit\Framework\TestCase;

/**
 * Die Prüfpunkte des Prognosetagebuchs.
 *
 * Sie entscheiden, wann mitgeschrieben wird. Wird ein Punkt zu früh als erreicht
 * gemeldet, steht im Tagebuch eine Zahl unter der falschen Überschrift — und die spätere
 * Bewertung vergleicht Stände, die nichts miteinander zu tun haben.
 */
final class ForecastCheckpointTest extends TestCase
{
    public function testEachShareReachesTheFurthestPointBehindIt(): void
    {
        self::assertSame(ForecastCheckpoint::Start, ForecastCheckpoint::reachedBy(0.0));
        self::assertSame(ForecastCheckpoint::Start, ForecastCheckpoint::reachedBy(0.33));
        self::assertSame(ForecastCheckpoint::Third, ForecastCheckpoint::reachedBy(1 / 3));
        self::assertSame(ForecastCheckpoint::Third, ForecastCheckpoint::reachedBy(0.66));
        self::assertSame(ForecastCheckpoint::TwoThirds, ForecastCheckpoint::reachedBy(2 / 3));
        self::assertSame(ForecastCheckpoint::TwoThirds, ForecastCheckpoint::reachedBy(1.0));
    }

    public function testEveryPointNamesItselfForTheCatalogue(): void
    {
        self::assertSame('forecast.checkpoint.start', ForecastCheckpoint::Start->label());
        self::assertSame('forecast.checkpoint.third', ForecastCheckpoint::Third->label());
        self::assertSame('forecast.checkpoint.two_thirds', ForecastCheckpoint::TwoThirds->label());
    }

    public function testTheSharesRiseWithThePoints(): void
    {
        self::assertSame(0.0, ForecastCheckpoint::Start->share());
        self::assertGreaterThan(ForecastCheckpoint::Third->share(), ForecastCheckpoint::TwoThirds->share());
    }

    public function testEveryConfidenceNamesItselfForTheCatalogue(): void
    {
        self::assertSame('forecast.confidence.weak', ForecastConfidence::Weak->label());
        self::assertSame('forecast.confidence.fair', ForecastConfidence::Fair->label());
        self::assertSame('forecast.confidence.solid', ForecastConfidence::Solid->label());
    }
}
