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
 * Das Verfahren rechnet den Vorjahresverbrauch mit dem Verhältnis der Heizgradtage um. Anders
 * als das saisonale stützt es sich nicht auf den Zwischenstand und sagt deshalb auch ohne
 * Zwischenablesung etwas.
 *
 * Ohne Wetterquelle wird es nicht angeboten. Ein geschätztes Verhältnis wäre eine erfundene
 * Grundlage.
 */
final readonly class WeatherAdjustedForecast implements ForecastMethod
{
    public function key(): string
    {
        return 'weather_adjusted';
    }

    public function supports(ForecastInput $input): bool
    {
        $ratio = $input->weatherRatio;

        return null !== $ratio && $ratio > 0.0 && [] !== $input->measuredHistory();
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

        // Auf Tausendstel gerechnet: `scaledTo` nimmt ganze Zahlen. Die Länge der Perioden
        // steckt bereits in ihren Gradtagsummen.
        $factor = max((int) round((float) $input->weatherRatio * 1000), 1);

        return new Forecast(
            $this->key(),
            $previous->total->scaledTo(1000, $factor),
            // Ab drei Vorperioden gilt sie als mittel. Gewählter Richtwert, nicht gemessen.
            \count($history) > 2 ? ForecastConfidence::Fair : ForecastConfidence::Weak,
            \count($history),
            'forecast.basis.weather_adjusted',
        );
    }
}
