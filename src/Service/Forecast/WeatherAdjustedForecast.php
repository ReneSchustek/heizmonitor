<?php

declare(strict_types=1);

namespace App\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastInput;
use App\ValueObject\Quantity;

/**
 * Der Vorjahreswert, um die Witterung dieses Jahres bereinigt.
 *
 * Ein milder Winter senkt den Verbrauch, ohne dass jemand sein Verhalten geändert hätte.
 * Wer das Vorjahr ohne Bereinigung fortschreibt, erwartet in einem milden Jahr zu viel und
 * in einem strengen zu wenig — und hält den Unterschied hinterher für eine Verhaltens- oder
 * Abrechnungsfrage.
 *
 * Das Verfahren nimmt deshalb den Vorjahresverbrauch und skaliert ihn mit dem Verhältnis der
 * Heizgradtage: Sind bis zum Stichtag 60 % der Heizgradtage angefallen und war das Vorjahr
 * insgesamt ähnlich kalt, ergibt der bisher gemessene Verbrauch die Erwartung. Anders als
 * das saisonale Verfahren stützt es sich auf den Vorjahreswert und nicht auf den
 * Zwischenstand — es sagt etwas, wo noch keine Zwischenablesung vorliegt.
 *
 * Ohne Wetterquelle wird es nicht angeboten. Ein geschätzter Gradtaganteil
 * wäre eine erfundene Grundlage.
 */
final readonly class WeatherAdjustedForecast implements ForecastMethod
{
    public function key(): string
    {
        return 'weather_adjusted';
    }

    public function supports(ForecastInput $input): bool
    {
        $share = $input->degreeDayShare;

        return null !== $share && $share > 0.0 && [] !== $input->measuredHistory();
    }

    public function refusal(): string
    {
        return 'forecast.refused.no_weather_or_history';
    }

    public function forecast(ForecastInput $input): Forecast
    {
        $history = $input->measuredHistory();
        $previous = $history[\count($history) - 1];
        \assert($previous->total instanceof Quantity);

        $expected = $previous->total->scaledTo(max($previous->days(), 1), $input->totalDays());
        $soFar = $input->soFar;
        $share = (float) $input->degreeDayShare;

        // Ohne Zwischenstand bleibt es bei der Erwartung aus dem Vorjahr; mit ihm wird sie
        // um das Verhältnis zwischen gemessenem und witterungsbedingt erwartetem Verbrauch
        // korrigiert.
        if (!$soFar instanceof Quantity || $expected->isZero()) {
            return $this->result($expected, \count($history), ForecastConfidence::Weak);
        }

        $expectedSoFar = $expected->scaledTo(1000, max((int) round($share * 1000), 1));

        if ($expectedSoFar->isZero()) {
            return $this->result($expected, \count($history), ForecastConfidence::Weak);
        }

        // Das Verhältnis wird auf Tausendstel gerechnet und nicht als Gleitkommazahl
        // geführt: Ein Faktor über `float` brächte genau die Drift zurück, gegen die
        // `Quantity` antritt.
        $factor = (int) bcdiv(bcmul($soFar->amount, '1000', Quantity::SCALE), $expectedSoFar->amount, 0);
        // Ab der Hälfte gilt sie als sicher. Gewählter Richtwert, nicht gemessen.
        $confidence = $share >= 0.5 ? ForecastConfidence::Solid : ForecastConfidence::Fair;

        // Nichts verbraucht heißt nichts erwartet — und nicht der Vorjahreswert.
        return $factor < 1
            ? $this->result(Quantity::zero($expected->unit), \count($history), $confidence)
            : $this->result($expected->scaledTo(1000, $factor), \count($history), $confidence);
    }

    private function result(Quantity $value, int $points, ForecastConfidence $confidence): Forecast
    {
        return new Forecast($this->key(), $value, $confidence, $points, 'forecast.basis.weather_adjusted');
    }
}
