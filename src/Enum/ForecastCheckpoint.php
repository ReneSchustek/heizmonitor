<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Der Stand einer Periode, zu dem eine Hochrechnung festgehalten wird.
 *
 * Eine Prognose, die niemand festgehalten hat, lässt sich später nicht prüfen. Der
 * Zwischenstand einer laufenden Periode wird beim Abschluss durch den abgerechneten Wert
 * ersetzt; wer hinterher wissen will, was ein Verfahren nach einem Drittel gesagt hätte,
 * findet die Grundlage dafür nicht mehr vor. Deshalb wird zu diesen Punkten mitgeschrieben.
 *
 * Drei Punkte und nicht zwölf: Jeder weitere Punkt vervielfacht die Zeilen, ohne die Frage
 * besser zu beantworten — sie lautet „taugt das Verfahren früh oder erst spät".
 */
enum ForecastCheckpoint: string
{
    /** Zu Beginn, ohne Zwischenablesung — hier sagt nur der Vorperiodenvergleich etwas. */
    case Start = 'start';

    case Third = 'third';

    case TwoThirds = 'two_thirds';

    /**
     * Der Anteil der Periode, ab dem dieser Punkt erreicht ist.
     */
    public function share(): float
    {
        return match ($this) {
            self::Start => 0.0,
            self::Third => 1 / 3,
            self::TwoThirds => 2 / 3,
        };
    }

    public function label(): string
    {
        return 'forecast.checkpoint.'.$this->value;
    }

    /**
     * Der weiteste Punkt, den dieser Anteil erreicht hat.
     */
    public static function reachedBy(float $share): self
    {
        return match (true) {
            $share >= self::TwoThirds->share() => self::TwoThirds,
            $share >= self::Third->share() => self::Third,
            default => self::Start,
        };
    }
}
