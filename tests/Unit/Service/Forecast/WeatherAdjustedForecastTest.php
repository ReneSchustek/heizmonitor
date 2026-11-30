<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\Service\Forecast\WeatherAdjustedForecast;
use App\Tests\Support\BuildsForecastInput;
use PHPUnit\Framework\TestCase;

/**
 * Der Vorperiodenwert, um die Witterung dieses Jahres bereinigt.
 *
 * Ein milder Winter senkt den Verbrauch, ohne dass jemand sein Verhalten geändert hätte.
 * Wer das Vorjahr ohne Bereinigung fortschreibt, hält den Unterschied hinterher für eine
 * Verhaltens- oder Abrechnungsfrage.
 */
final class WeatherAdjustedForecastTest extends TestCase
{
    use BuildsForecastInput;

    public function testTheReadingIsMeasuredAgainstWhatTheWeatherLetExpect(): void
    {
        // Erwartet wären nach der halben Heizsaison 100 Einheiten, abgelesen sind 500 —
        // das Fünffache, also 1000 statt der 200 aus dem Vorjahr.
        $forecast = (new WeatherAdjustedForecast())->forecast(
            $this->input('500', self::HALF_WAY, [$this->closedYear('730')], 0.5),
        );

        self::assertSame('1000.000', $forecast->value->amount);
        self::assertSame('weather_adjusted', $forecast->method);
        self::assertSame(1, $forecast->supportPoints);
        self::assertSame(ForecastConfidence::Solid, $forecast->confidence);
    }

    public function testWithoutAReadingItStaysWithThePreviousPeriod(): void
    {
        // Es ist das einzige witterungsabhängige Verfahren, das ohne Zwischenstand etwas
        // sagt — und es sagt dann bescheiden „wie zuletzt".
        $forecast = (new WeatherAdjustedForecast())->forecast(
            $this->input(null, null, [$this->closedYear('730')], 0.5),
        );

        self::assertSame('200.000', $forecast->value->amount);
        self::assertSame(ForecastConfidence::Weak, $forecast->confidence);
    }

    public function testEarlyInTheSeasonTheBasisIsThinner(): void
    {
        $forecast = (new WeatherAdjustedForecast())->forecast(
            $this->input('500', self::HALF_WAY, [$this->closedYear('730')], 0.25),
        );

        self::assertSame('2000.000', $forecast->value->amount);
        self::assertSame(ForecastConfidence::Fair, $forecast->confidence);
    }

    public function testNothingConsumedMeansNothingExpected(): void
    {
        // Und nicht der Vorjahreswert: Wer bis zur halben Heizsaison nichts verbraucht hat,
        // bekommt keine Erwartung aus einem Jahr, das es so nicht mehr gibt.
        $forecast = (new WeatherAdjustedForecast())->forecast(
            $this->input('0', self::HALF_WAY, [$this->closedYear('730')], 0.5),
        );

        self::assertSame('0.000', $forecast->value->amount);
    }

    public function testAPreviousPeriodWithoutConsumptionCarriesNoRatio(): void
    {
        $forecast = (new WeatherAdjustedForecast())->forecast(
            $this->input('500', self::HALF_WAY, [$this->closedYear('0')], 0.5),
        );

        self::assertSame('0.000', $forecast->value->amount);
        self::assertSame(ForecastConfidence::Weak, $forecast->confidence);
    }

    public function testAnExpectationTooSmallToDivideByStaysUnadjusted(): void
    {
        // Der erwartete Zwischenstand fällt unter die dritte Nachkommastelle. Durch ihn zu
        // teilen ergäbe eine Zahl, die von einer Rundung abhängt.
        $forecast = (new WeatherAdjustedForecast())->forecast(
            $this->input('500', self::HALF_WAY, [$this->closedYear('0.365')], 0.0001),
        );

        self::assertSame('0.100', $forecast->value->amount);
        self::assertSame(ForecastConfidence::Weak, $forecast->confidence);
    }

    public function testItNeedsBothWeatherAndAClosedPeriod(): void
    {
        $method = new WeatherAdjustedForecast();

        self::assertFalse($method->supports($this->input('500', self::HALF_WAY, [$this->closedYear('730')])));
        self::assertFalse($method->supports($this->input('500', self::HALF_WAY, [], 0.5)));
        self::assertFalse($method->supports($this->input(null, null, [$this->unmeasuredYear()], 0.5)));
        self::assertTrue($method->supports($this->input(null, null, [$this->closedYear('730')], 0.5)));
        self::assertSame('forecast.refused.no_weather_or_history', $method->refusal());
    }
}
