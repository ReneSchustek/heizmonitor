<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Enum\ForecastConfidence;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastRange;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Die Spannweite der anwendbaren Verfahren.
 *
 * Sie ist die Auskunft, nicht der Einzelwert. Wenn linear 1.140 und wetterbereinigt 980
 * Einheiten ergibt, ist der Unterschied die eigentliche Information — eine einzelne Zahl
 * täuschte eine Genauigkeit vor, die es nicht gibt.
 */
final class ForecastRangeTest extends TestCase
{
    public function testTheLowestAndHighestAreFoundRegardlessOfOrder(): void
    {
        $range = new ForecastRange(null, [
            $this->forecast('linear', '1140'),
            $this->forecast('weather_adjusted', '980'),
            $this->forecast('previous_year', '1050'),
        ]);

        self::assertSame('980.000', $range->lowest()?->value->amount);
        self::assertSame('1140.000', $range->highest()?->value->amount);
        self::assertTrue($range->spans());
    }

    public function testOneVerdictIsNoSpan(): void
    {
        $range = new ForecastRange(null, [$this->forecast('linear', '1140')]);

        self::assertFalse($range->spans());
        self::assertSame($range->lowest(), $range->highest());
    }

    public function testTwoVerdictsThatAgreeAreNoSpanEither(): void
    {
        $range = new ForecastRange(null, [
            $this->forecast('linear', '1000'),
            $this->forecast('previous_year', '1000'),
        ]);

        self::assertFalse($range->spans());
    }

    public function testWithoutAVerdictThereIsNothing(): void
    {
        $range = new ForecastRange(null, [], ['linear' => 'forecast.refused.no_interim']);

        self::assertTrue($range->isEmpty());
        self::assertNull($range->lowest());
        self::assertNull($range->highest());
        self::assertFalse($range->spans());
        self::assertSame(['linear' => 'forecast.refused.no_interim'], $range->refusals);
    }

    public function testTheMethodCarriesItsOwnLabel(): void
    {
        self::assertSame('forecast.method.linear', $this->forecast('linear', '1')->label());
    }

    private function forecast(string $method, string $value): Forecast
    {
        return new Forecast($method, Quantity::of($value), ForecastConfidence::Fair, 3, 'forecast.basis.'.$method);
    }
}
