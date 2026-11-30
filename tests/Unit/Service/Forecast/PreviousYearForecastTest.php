<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\Service\Forecast\PreviousYearForecast;
use App\Tests\Support\BuildsForecastInput;
use PHPUnit\Framework\TestCase;

/**
 * Die Erwartung „so viel wie zuletzt".
 *
 * Das einzige Verfahren, das am ersten Tag einer Periode etwas sagt. Was es sagt, ist
 * bescheiden — und bei unverändertem Haushalt oft die beste verfügbare Aussage.
 */
final class PreviousYearForecastTest extends TestCase
{
    use BuildsForecastInput;

    public function testDifferentPeriodLengthsAreConvertedAndNotIgnored(): void
    {
        // 730 Einheiten in 365 Tagen, gerechnet auf hundert Tage: 200.
        $forecast = (new PreviousYearForecast())->forecast($this->input(null, null, [$this->closedYear('730')]));

        self::assertSame('200.000', $forecast->value->amount);
        self::assertSame('previous_year', $forecast->method);
        self::assertSame(1, $forecast->supportPoints);
        self::assertSame(ForecastConfidence::Weak, $forecast->confidence);
    }

    public function testTheLatestClosedPeriodDecides(): void
    {
        // Die jüngste Periode und nicht das Mittel: „wie zuletzt" heißt zuletzt.
        $forecast = (new PreviousYearForecast())->forecast($this->input(null, null, [
            $this->closedYear('365', '2022-01-01', '2022-12-31'),
            $this->closedYear('730'),
        ]));

        self::assertSame('200.000', $forecast->value->amount);
    }

    public function testMoreThanTwoPeriodsRaiseTheConfidence(): void
    {
        $forecast = (new PreviousYearForecast())->forecast($this->input(null, null, [
            $this->closedYear('730', '2021-01-01', '2021-12-31'),
            $this->closedYear('730', '2022-01-01', '2022-12-31'),
            $this->closedYear('730'),
        ]));

        self::assertSame(ForecastConfidence::Fair, $forecast->confidence);
        self::assertSame(3, $forecast->supportPoints);
    }

    public function testWithoutAClosedPeriodItIsNotOffered(): void
    {
        $method = new PreviousYearForecast();

        self::assertFalse($method->supports($this->input('500', self::HALF_WAY)));
        self::assertFalse($method->supports($this->input(null, null, [$this->unmeasuredYear()])));
        self::assertTrue($method->supports($this->input(null, null, [$this->closedYear('730')])));
        self::assertSame('forecast.refused.no_history', $method->refusal());
    }
}
