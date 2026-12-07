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

    public function testAColderPeriodRaisesThePreviousConsumption(): void
    {
        // Ein Viertel mehr Heizgradtage als in der Vorperiode: aus 730 werden 912,5.
        $forecast = (new WeatherAdjustedForecast())->forecast(
            $this->input(history: [$this->closedYear('730')], weatherRatio: 1.25),
        );

        self::assertSame('912.500', $forecast->value->amount);
        self::assertSame('weather_adjusted', $forecast->method);
        self::assertSame(1, $forecast->supportPoints);
        self::assertSame(ForecastConfidence::Weak, $forecast->confidence);
    }

    public function testTheInterimReadingDoesNotEnter(): void
    {
        // Sonst wäre es dasselbe wie das saisonale Verfahren.
        $forecast = (new WeatherAdjustedForecast())->forecast(
            $this->input('500', self::HALF_WAY, [$this->closedYear('730')], 0.5, 0.5),
        );

        self::assertSame('365.000', $forecast->value->amount);
    }

    public function testItNeedsBothWeatherAndAClosedPeriod(): void
    {
        $method = new WeatherAdjustedForecast();

        self::assertFalse($method->supports($this->input(history: [$this->closedYear('730')])));
        self::assertFalse($method->supports($this->input(weatherRatio: 1.0)));
        self::assertFalse($method->supports($this->input(history: [$this->unmeasuredYear()], weatherRatio: 1.0)));
        self::assertTrue($method->supports($this->input(history: [$this->closedYear('730')], weatherRatio: 1.0)));
        self::assertSame('forecast.refused.no_weather_or_history', $method->refusal());
    }
}
