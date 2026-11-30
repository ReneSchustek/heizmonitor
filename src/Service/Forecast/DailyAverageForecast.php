<?php

declare(strict_types=1);

namespace App\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastInput;
use App\ValueObject\Quantity;

/**
 * Der bisherige Verbrauch, fortgeschrieben mit dem Tagesmittel der abgeschlossenen Perioden.
 *
 * Das ist etwas anderes als die lineare Hochrechnung, auch wenn es ähnlich klingt: Die
 * lineare schreibt den Verlauf dieser Periode fort, dieses Verfahren nimmt für die
 * Resttage den mittleren Tagesverbrauch der vergangenen Perioden. Wer im Februar steht,
 * bekommt damit nicht die Heizsaison auf das ganze Jahr hochgerechnet, sondern die bisher
 * gemessenen Einheiten plus das, was der Rest des Jahres erfahrungsgemäß kostet.
 *
 * Es braucht deshalb beides: den Zwischenstand und mindestens eine abgeschlossene Periode.
 */
final readonly class DailyAverageForecast implements ForecastMethod
{
    public function key(): string
    {
        return 'daily_average';
    }

    public function supports(ForecastInput $input): bool
    {
        return $input->hasInterimReading() && $input->historicalDailyAverage() instanceof Quantity;
    }

    public function refusal(): string
    {
        return 'forecast.refused.no_interim_or_history';
    }

    public function forecast(ForecastInput $input): Forecast
    {
        $daily = $input->historicalDailyAverage();
        \assert($daily instanceof Quantity && $input->soFar instanceof Quantity);

        $remaining = (int) $input->remainingDays();
        $rest = $remaining > 0 ? $daily->scaledTo(1, $remaining) : Quantity::zero($daily->unit);

        return new Forecast(
            $this->key(),
            $input->soFar->plus($rest),
            // Ab zwei Perioden gilt sie als mittel. Gewählter Richtwert, nicht gemessen.
            \count($input->measuredHistory()) > 1 ? ForecastConfidence::Fair : ForecastConfidence::Weak,
            \count($input->measuredHistory()),
            'forecast.basis.daily_average',
        );
    }
}
