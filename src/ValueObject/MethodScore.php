<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\ForecastCheckpoint;

/**
 * Wie nah ein Verfahren an dem lag, was tatsächlich eintrat.
 *
 * Die mittlere Abweichung wird als Betrag gebildet. Ein Verfahren, das einmal um 20
 * Prozent zu hoch und einmal um 20 Prozent zu tief lag, hätte mit Vorzeichen eine
 * Abweichung von null — und sähe damit besser aus als eines, das zweimal um fünf Prozent
 * danebenlag.
 *
 * Die Zahl der Prüfungen gehört dazu. Ein Verfahren mit einer einzigen Prüfung steht
 * nicht deshalb vorn, weil es gut ist.
 */
final readonly class MethodScore
{
    public function __construct(
        public string $method,
        public ForecastCheckpoint $checkpoint,
        /** Wie oft dieses Verfahren an diesem Punkt geprüft werden konnte. */
        public int $checks,
        /** Die mittlere absolute Abweichung in Prozent. */
        public float $averageDeviation,
    ) {
    }

    public function label(): string
    {
        return 'forecast.method.'.$this->method;
    }
}
