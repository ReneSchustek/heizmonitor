<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie fein ein Verlauf gezeichnet wird.
 *
 * Die Auflösung folgt dem Zeitraum. Ein Jahr in Fünf-Minuten-Schritten wären
 * hunderttausend Punkte in einer Zeichnung, die tausend Bildpunkte breit ist — und eine
 * Tabelle darunter, die niemand liest.
 *
 * Der Wechsel wird benannt. Wer zwei Zeiträume nebeneinanderhält, soll wissen, dass der
 * eine aus Messpunkten und der andere aus Tagesmitteln gezeichnet ist.
 */
enum ChartResolution: string
{
    /** Jeder Messpunkt einzeln — bis zu einem Tag. */
    case Raw = 'raw';

    /** Stündliche Mittel aus den Rohdaten — bis zu einer Woche. */
    case Hourly = 'hourly';

    /** Tageswerte aus der Verdichtung — darüber hinaus. */
    case Daily = 'daily';

    public function label(): string
    {
        return 'chart.resolution.'.$this->value;
    }

    /**
     * Der größte Abstand zwischen zwei Punkten, der noch keine Lücke ist — in Sekunden.
     *
     * Darüber wird die Linie unterbrochen. Eine durchgezogene Linie über acht fehlende
     * Stunden behauptet Messwerte, die es nicht gibt.
     */
    public function gapSeconds(): int
    {
        // Stündlich und täglich: zwei Takte der Auflösung, wie in gapSecondsFor().
        return match ($this) {
            self::Raw => 1800,
            self::Hourly => 7200,
            self::Daily => 172800,
        };
    }

    /**
     * Die Schwelle für eine einzelne Reihe — aus ihrem eigenen Takt.
     *
     * Eine Schwelle für alle Reihen zerlegt die langsamen. Eine Steckdose meldet
     * stündlich, ein Sollwert nur bei Änderung; an der halben Stunde der Rohauflösung
     * gemessen bestünde jede dieser Reihen aus lauter Abschnitten mit einem einzigen Punkt
     * — und eine Linie aus einem Punkt zeichnet nichts.
     *
     * Zwei eigene Takte, wie überall in der Anwendung. Nach zwei ausgefallenen Meldungen
     * gilt eine Kachel als veraltet; nach derselben Regel endet hier der Abschnitt.
     * Gerechnet wird über den mittleren Abstand und nicht über den Durchschnitt: Den
     * verschöbe ein einziger Ausfall.
     *
     * @param list<int> $moments die Zeitpunkte der Reihe in Sekunden, aufsteigend
     */
    public function gapSecondsFor(array $moments): int
    {
        $distances = [];

        for ($index = 1; $index < \count($moments); ++$index) {
            $distances[] = $moments[$index] - $moments[$index - 1];
        }

        if ([] === $distances) {
            return $this->gapSeconds();
        }

        sort($distances);

        // Median der Abstände, verdoppelt: zwei ausgefallene Meldungen trennen den Abschnitt.
        return max($this->gapSeconds(), 2 * $distances[intdiv(\count($distances), 2)]);
    }

    /**
     * Welche Auflösung zu einem Zeitraum passt.
     */
    public static function forSeconds(int $seconds): self
    {
        return match (true) {
            $seconds <= 86400 => self::Raw,
            $seconds <= 7 * 86400 => self::Hourly,
            default => self::Daily,
        };
    }
}
