<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\Service\Forecast\SeasonalForecast;
use App\Tests\Support\BuildsForecastInput;
use PHPUnit\Framework\TestCase;

/**
 * Der Zwischenstand, verteilt über die Heizsaison statt über den Kalender.
 *
 * Der Anteil kommt aus Wetterdaten und nicht aus der eigenen Heizaktivität. Die eigene
 * Messung zur Verteilung des abgerechneten Verbrauchs heranzuziehen schlösse die Trennung
 * beider Größen aus. Solange keine Wetterquelle eingerichtet ist, wird das
 * Verfahren nicht angeboten — geprüft ist es trotzdem, damit es am Tag der Anbindung
 * rechnet und nicht erst dann geschrieben wird.
 */
final class SeasonalForecastTest extends TestCase
{
    use BuildsForecastInput;

    public function testTheShareOfDegreeDaysDecidesAndNotTheShareOfDays(): void
    {
        // Nach der Hälfte der Tage, aber erst vier Zehnteln der Heizgradtage: Die lineare
        // Rechnung ergäbe 1000, diese 1250.
        $forecast = (new SeasonalForecast())->forecast($this->input('500', self::HALF_WAY, [], 0.4));

        self::assertSame('1250.000', $forecast->value->amount);
        self::assertSame('seasonal', $forecast->method);
        self::assertSame(50, $forecast->supportPoints);
        self::assertSame('forecast.basis.seasonal', $forecast->basis);
    }

    public function testPastHalfTheHeatingSeasonTheBasisCarries(): void
    {
        $fair = (new SeasonalForecast())->forecast($this->input('500', self::HALF_WAY, [], 0.4));
        $solid = (new SeasonalForecast())->forecast($this->input('500', self::HALF_WAY, [], 0.8));

        self::assertSame(ForecastConfidence::Fair, $fair->confidence);
        self::assertSame(ForecastConfidence::Solid, $solid->confidence);
        self::assertSame('625.000', $solid->value->amount);
    }

    public function testWithoutWeatherItIsNotOfferedAndSaysWhy(): void
    {
        $method = new SeasonalForecast();

        self::assertFalse($method->supports($this->input('500', self::HALF_WAY)));
        self::assertFalse($method->supports($this->input('500', self::HALF_WAY, [], 0.0)));
        self::assertFalse($method->supports($this->input(null, null, [], 0.4)));
        self::assertTrue($method->supports($this->input('500', self::HALF_WAY, [], 0.4)));
        self::assertSame('forecast.refused.no_weather', $method->refusal());
    }
}
