<?php

declare(strict_types=1);

namespace App\Service\Forecast;

use App\Enum\ForecastConfidence;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastInput;
use App\ValueObject\Quantity;

/**
 * Der bisherige Verbrauch, auf die Länge der Periode hochgerechnet.
 *
 * Das einfachste Verfahren und das mit den wenigsten Annahmen: Es unterstellt, dass der
 * Rest der Periode so weitergeht wie der bisherige Teil. Für ein Abrechnungsjahr, das im
 * Dezember beginnt, ist das im Februar eine schlechte Annahme — die Heizsaison ist dann
 * nicht repräsentativ für den Sommer. Deshalb steht die Selbsteinschätzung dabei, und
 * deshalb zeigt die Oberfläche eine Spannweite statt dieser einen Zahl.
 *
 * Es braucht nichts als den Zwischenstand und seinen Stichtag; es ist damit oft das
 * einzige, das im ersten Abrechnungsjahr überhaupt zur Verfügung steht.
 */
final readonly class LinearForecast implements ForecastMethod
{
    /**
     * Unter diesem Anteil der Periode ist die Hochrechnung wenig wert.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const float THIN = 0.25;

    /** Ab diesem Anteil trägt sie. Gewählter Richtwert, nicht gemessen. */
    private const float SOLID = 0.75;

    public function key(): string
    {
        return 'linear';
    }

    public function supports(ForecastInput $input): bool
    {
        return $input->hasInterimReading();
    }

    public function refusal(): string
    {
        return 'forecast.refused.no_interim';
    }

    public function forecast(ForecastInput $input): Forecast
    {
        $elapsed = $input->elapsedDays();
        \assert(null !== $elapsed && $input->soFar instanceof Quantity);

        return new Forecast(
            $this->key(),
            $input->soFar->scaledTo($elapsed, $input->totalDays()),
            $this->confidenceOf((float) $input->elapsedShare()),
            $elapsed,
            'forecast.basis.linear',
        );
    }

    private function confidenceOf(float $share): ForecastConfidence
    {
        return match (true) {
            $share >= self::SOLID => ForecastConfidence::Solid,
            $share >= self::THIN => ForecastConfidence::Fair,
            default => ForecastConfidence::Weak,
        };
    }
}
