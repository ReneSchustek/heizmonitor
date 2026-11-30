<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Enum\ForecastCheckpoint;
use App\ValueObject\ForecastReview;
use App\ValueObject\MethodScore;
use PHPUnit\Framework\TestCase;

/**
 * Welches Verfahren bisher am nächsten lag.
 *
 * Eine Beobachtung, keine Empfehlung. Bei zwei Perioden sagt sie nichts, und die
 * Anwendung spricht das aus, statt eine Rangfolge hinzustellen, die wie ein Urteil aussieht.
 */
final class ForecastReviewTest extends TestCase
{
    public function testTheFirstScoreIsTheClosest(): void
    {
        $review = new ForecastReview([
            new MethodScore('previous_year', ForecastCheckpoint::Start, 3, 4.2),
            new MethodScore('linear', ForecastCheckpoint::Third, 3, 11.8),
        ], 3);

        self::assertSame('previous_year', $review->closest()?->method);
        self::assertSame('forecast.method.previous_year', $review->scores[0]->label());
        self::assertTrue($review->isMeaningful());
        self::assertFalse($review->isEmpty());
    }

    public function testTwoPeriodsAreNotEnoughToJudge(): void
    {
        $review = new ForecastReview([new MethodScore('linear', ForecastCheckpoint::Third, 2, 3.0)], 2);

        self::assertFalse($review->isMeaningful());
    }

    public function testWithoutRecordsThereIsNothingToJudge(): void
    {
        $review = new ForecastReview([], 0);

        self::assertTrue($review->isEmpty());
        self::assertNull($review->closest());
        self::assertFalse($review->isMeaningful());
    }
}
