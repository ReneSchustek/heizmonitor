<?php

declare(strict_types=1);

namespace App\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastInput;
use App\ValueObject\Quantity;

/**
 * Der Zwischenstand, verteilt über die Heizsaison statt über den Kalender.
 *
 * Ein Abrechnungsjahr verbraucht sich nicht gleichmäßig. Wer am 1. Dezember beginnt und
 * Ende Februar ein Viertel des Jahres hinter sich hat, hat weit mehr als ein Viertel des
 * Jahresverbrauchs hinter sich — die kalten Monate liegen am Anfang. Eine lineare
 * Hochrechnung überschätzt dort erheblich.
 *
 * Dieses Verfahren rechnet deshalb nicht mit dem Anteil der Tage, sondern mit dem Anteil
 * der Heizgradtage: Wenn bis zum Stichtag 60 % der Heizgradtage der Periode angefallen
 * sind, entsprechen die abgelesenen Einheiten 60 % des zu erwartenden Verbrauchs.
 *
 * Der Anteil kommt aus Wetterdaten, nicht aus der eigenen Heizaktivität. Die
 * Heizaktivität zur Verteilung des Verbrauchs heranzuziehen hieße, den Verbrauch von der
 * eigenen Messung abhängig zu machen, und das schließt die Trennung beider Größen aus.
 * Solange keine Wetterquelle eingerichtet ist, wird das Verfahren nicht
 * angeboten und nennt den Grund.
 */
final readonly class SeasonalForecast implements ForecastMethod
{
    public function key(): string
    {
        return 'seasonal';
    }

    public function supports(ForecastInput $input): bool
    {
        $share = $input->degreeDayShare;

        return $input->hasInterimReading() && null !== $share && $share > 0.0;
    }

    public function refusal(): string
    {
        return 'forecast.refused.no_weather';
    }

    public function forecast(ForecastInput $input): Forecast
    {
        \assert($input->soFar instanceof Quantity);
        $share = (float) $input->degreeDayShare;

        // Auf tausendstel Anteile gerechnet: `scaledTo` nimmt ganze Zahlen, und ein
        // Gleitkommafaktor brächte genau die Drift zurück, gegen die `Quantity` antritt.
        $elapsed = max((int) round($share * 1000), 1);

        return new Forecast(
            $this->key(),
            $input->soFar->scaledTo($elapsed, 1000),
            // Ab der Hälfte gilt sie als sicher. Gewählter Richtwert, nicht gemessen.
            $share >= 0.5 ? ForecastConfidence::Solid : ForecastConfidence::Fair,
            (int) $input->elapsedDays(),
            'forecast.basis.seasonal',
        );
    }
}
