<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\ForecastConfidence;

/**
 * Eine Hochrechnung auf das Ende einer Abrechnungsperiode.
 *
 * Sie trägt ihr Prognose-Etikett an der Zahl und nicht in einer Fußzeile, auch im Export,
 * wo keine Fußzeile mitreist. Wer eine Prognose für
 * eine Ablesung hält, argumentiert mit einer Zahl, die niemand gemessen hat.
 *
 * Die Grundlage gehört dazu: welches Verfahren, wie viele Stützpunkte, welcher Zeitraum.
 * Ohne sie ließe sich nicht sagen, ob die Zahl aus zwei Wochen oder aus zehn Monaten stammt.
 */
final readonly class Forecast
{
    public function __construct(
        /** Der Schlüssel des Verfahrens — er steht in der Adresszeile und im Export. */
        public string $method,
        public Quantity $value,
        public ForecastConfidence $confidence,
        /** Wie viele Werte in die Rechnung eingegangen sind. */
        public int $supportPoints,
        /** Der Übersetzungsschlüssel der Grundlage, in verständlichem Deutsch. */
        public string $basis,
    ) {
    }

    public function label(): string
    {
        return 'forecast.method.'.$this->method;
    }
}
