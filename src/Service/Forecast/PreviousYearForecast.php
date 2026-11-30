<?php

declare(strict_types=1);

namespace App\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastInput;
use App\ValueObject\Quantity;

/**
 * Die Erwartung „so viel wie im Vorjahr", auf die Länge dieser Periode gerechnet.
 *
 * Es braucht keinen Zwischenstand und ist damit das einzige Verfahren, das schon am
 * ersten Tag einer Periode etwas sagen kann. Was es sagt, ist bescheiden: dass es wird wie
 * zuletzt. Genau das ist bei einem unveränderten Haushalt oft die beste verfügbare Aussage —
 * und sie steht nicht allein, sondern neben den Verfahren, die den laufenden Verlauf kennen.
 *
 * Unterschiedliche Periodenlängen werden gerechnet, nicht übergangen. Ein Vorjahr mit
 * 366 Tagen gegen ein laufendes mit 365 ergäbe sonst eine Erwartung, die um einen Tag
 * danebenliegt.
 */
final readonly class PreviousYearForecast implements ForecastMethod
{
    public function key(): string
    {
        return 'previous_year';
    }

    public function supports(ForecastInput $input): bool
    {
        return [] !== $input->measuredHistory();
    }

    public function refusal(): string
    {
        return 'forecast.refused.no_history';
    }

    public function forecast(ForecastInput $input): Forecast
    {
        $history = $input->measuredHistory();
        $previous = $history[\count($history) - 1];
        \assert($previous->total instanceof Quantity);

        return new Forecast(
            $this->key(),
            $previous->total->scaledTo(max($previous->days(), 1), $input->totalDays()),
            // Ab drei Vorperioden gilt sie als mittel. Gewählter Richtwert, nicht gemessen.
            \count($history) > 2 ? ForecastConfidence::Fair : ForecastConfidence::Weak,
            \count($history),
            'forecast.basis.previous_year',
        );
    }
}
