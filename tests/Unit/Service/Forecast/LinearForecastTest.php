<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\Service\Forecast\LinearForecast;
use App\Tests\Support\BuildsForecastInput;
use PHPUnit\Framework\TestCase;

/**
 * Die lineare Hochrechnung: der bisherige Verlauf, fortgeschrieben.
 *
 * Sie unterstellt, dass der Rest der Periode so weitergeht wie der bisherige Teil. Das
 * ist im Februar eines im Dezember begonnenen Abrechnungsjahres eine schlechte Annahme —
 * deshalb prüfen die Fälle hier vor allem, dass die Selbsteinschätzung mitwächst.
 */
final class LinearForecastTest extends TestCase
{
    use BuildsForecastInput;

    public function testHalfThePeriodDoublesTheReading(): void
    {
        // Fünfzig von hundert Tagen, 500 Einheiten: 500 mal 100 durch 50.
        $forecast = (new LinearForecast())->forecast($this->input('500', self::HALF_WAY));

        self::assertSame('1000.000', $forecast->value->amount);
        self::assertSame('linear', $forecast->method);
        self::assertSame(50, $forecast->supportPoints);
        self::assertSame('forecast.basis.linear', $forecast->basis);
    }

    public function testTheDayOfTheReadingCounts(): void
    {
        // Der erste Tag der Periode deckt einen Tag ab und nicht null — sonst teilte das
        // Verfahren am ersten Tag durch null.
        $forecast = (new LinearForecast())->forecast($this->input('4', self::PERIOD_FROM));

        self::assertSame('400.000', $forecast->value->amount);
        self::assertSame(1, $forecast->supportPoints);
    }

    public function testAThinBasisSaysSoItself(): void
    {
        $weak = (new LinearForecast())->forecast($this->input('100', '2025-01-10'));
        $fair = (new LinearForecast())->forecast($this->input('100', self::HALF_WAY));
        $solid = (new LinearForecast())->forecast($this->input('100', '2025-03-31'));

        self::assertSame(ForecastConfidence::Weak, $weak->confidence);
        self::assertSame(ForecastConfidence::Fair, $fair->confidence);
        self::assertSame(ForecastConfidence::Solid, $solid->confidence);
    }

    public function testWithoutAReadingItIsNotOffered(): void
    {
        $method = new LinearForecast();

        self::assertFalse($method->supports($this->input()));
        self::assertFalse($method->supports($this->input('500')));
        self::assertTrue($method->supports($this->input('500', self::HALF_WAY)));
        self::assertSame('forecast.refused.no_interim', $method->refusal());
    }

    public function testAReadingBeforeThePeriodIsNoReading(): void
    {
        // Ein Stichtag vor dem Beginn der Periode deckt nichts von ihr ab.
        self::assertFalse((new LinearForecast())->supports($this->input('500', '2024-12-31')));
    }
}
