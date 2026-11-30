<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\Service\Forecast\DailyAverageForecast;
use App\Tests\Support\BuildsForecastInput;
use PHPUnit\Framework\TestCase;

/**
 * Der Zwischenstand zuzüglich des Tagesmittels der Vorperioden.
 *
 * Der Unterschied zur linearen Hochrechnung ist der Kern dieser Klasse: Die lineare
 * schreibt den Verlauf dieser Periode fort, dieses Verfahren nimmt für die Resttage die
 * Erfahrung der vergangenen. Im Februar eines Dezemberjahres liegen beide weit auseinander,
 * und genau das ist die Auskunft.
 */
final class DailyAverageForecastTest extends TestCase
{
    use BuildsForecastInput;

    public function testTheRemainingDaysComeFromTheYearsBefore(): void
    {
        // 730 Einheiten in 365 Tagen sind zwei je Tag; fünfzig Resttage ergeben hundert
        // dazu — auf 500 abgelesene macht das 600.
        $forecast = (new DailyAverageForecast())->forecast(
            $this->input('500', self::HALF_WAY, [$this->closedYear('730')]),
        );

        self::assertSame('600.000', $forecast->value->amount);
        self::assertSame('daily_average', $forecast->method);
        self::assertSame(1, $forecast->supportPoints);
        self::assertSame(ForecastConfidence::Weak, $forecast->confidence);
    }

    public function testTheAverageIsWeightedByLength(): void
    {
        // Ein halbes Jahr mit 365 Einheiten und ein volles mit 730 ergeben zusammen 1095
        // Einheiten in 546 Tagen — zwei je Tag, nicht das Mittel aus zwei und zwei.
        $forecast = (new DailyAverageForecast())->forecast($this->input('500', self::HALF_WAY, [
            $this->closedYear('365', '2022-01-01', '2022-06-30'),
            $this->closedYear('730'),
        ]));

        self::assertSame('600.250', $forecast->value->amount);
        self::assertSame(2, $forecast->supportPoints);
        self::assertSame(ForecastConfidence::Fair, $forecast->confidence);
    }

    public function testAPeriodWithoutMeasurementIsNoSupportingPoint(): void
    {
        $method = new DailyAverageForecast();

        self::assertFalse($method->supports($this->input('500', self::HALF_WAY, [$this->unmeasuredYear()])));
    }

    public function testItNeedsBothTheReadingAndTheHistory(): void
    {
        $method = new DailyAverageForecast();

        self::assertFalse($method->supports($this->input('500', self::HALF_WAY)));
        self::assertFalse($method->supports($this->input(null, null, [$this->closedYear('730')])));
        self::assertTrue($method->supports($this->input('500', self::HALF_WAY, [$this->closedYear('730')])));
        self::assertSame('forecast.refused.no_interim_or_history', $method->refusal());
    }

    public function testOnTheLastDayNothingIsAddedForTheRest(): void
    {
        // Kein Resttag heißt keine Fortschreibung — und nicht ein negativer Aufschlag.
        $forecast = (new DailyAverageForecast())->forecast(
            $this->input('900', self::PERIOD_UNTIL, [$this->closedYear('730')]),
        );

        self::assertSame('900.000', $forecast->value->amount);
    }
}
