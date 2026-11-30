<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Worin ein Raum aus der Reihe fällt.
 *
 * Die Art gehört zur Beobachtung. „Das Bad fällt auf" ist keine Auskunft; „das Bad
 * heizte dreimal so lange wie der Median der Räume" ist eine. Erst die Art sagt, welche
 * Zahl verglichen wurde.
 *
 * Eine Art ist keine Ursache. Sie benennt die Kennzahl, nicht den Grund — den kennt die
 * Anwendung nicht.
 */
enum OutlierKind: string
{
    /** Heizdauer aus den erkannten Heizintervallen. */
    case HeatingActivity = 'heating_activity';

    /** Mittlere gemessene Temperatur. */
    case Temperature = 'temperature';

    /** Abstand zwischen gemessener Temperatur und Sollwert. */
    case TargetDeviation = 'target_deviation';

    public function label(): string
    {
        return 'dashboard.outlier.kind.'.$this->value;
    }

    /**
     * Der Text, der die Beobachtung ausspricht.
     */
    public function message(): string
    {
        return 'dashboard.outlier.text.'.$this->value;
    }

    /**
     * Die Einheit der verglichenen Zahl.
     */
    public function unit(): string
    {
        return match ($this) {
            self::HeatingActivity => 'measure.hours',
            self::Temperature => 'measure.celsius',
            self::TargetDeviation => 'measure.kelvin',
        };
    }

    /**
     * Ob sich die Abweichung sinnvoll als Vielfaches ausdrücken lässt.
     *
     * Bei Temperaturen nicht. „Doppelt so warm" ist bei 21 gegen 10,5 Grad keine
     * Aussage über Wärme, sondern über den willkürlichen Nullpunkt der Celsius-Skala.
     */
    public function comparesAsMultiple(): bool
    {
        return self::HeatingActivity === $this;
    }
}
