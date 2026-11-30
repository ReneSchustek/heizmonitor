<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Eine Kennzahl der Startseite: eine Zahl, ihre Veränderung und ihr Verlauf.
 *
 * Eine Zahl ohne Vergleich sagt wenig. „18 Heizstunden" ist erst dann eine Auskunft,
 * wenn danebensteht, dass es im Zeitraum davor 30 waren.
 *
 * Fehlt die Grundlage, bleibt der Wert leer. Kein Ersatzwert und keine Null — an der
 * sichtbarsten Stelle der Anwendung wäre eine erfundene Zahl der teuerste Platz für den
 * billigsten Fehler.
 */
final readonly class DashboardMetric
{
    /**
     * @param list<DailyValue>     $points     der Verlauf über die Tage des Zeitraums
     * @param array<string, float> $noteValues Platzhalter des Hinweises; formatiert wird in
     *                                         der Vorlage, wo die Sprache des Kontos gilt
     */
    public function __construct(
        public string $label,
        public string $unit,
        /** Das Zeichen vor der Beschriftung — der Dateiname im Zeichenverzeichnis. */
        public string $icon,
        public ?float $value,
        public Change $change,
        public array $points = [],
        public int $decimals = 1,
        /**
         * Ob die Achse bei null beginnt.
         *
         * Bei Mengen ja, bei Temperaturen nein. Heizstunden ab null gezeichnet sind
         * ehrlich; Raumtemperaturen ab null wären eine Reihe fast gleich langer Striche,
         * weil der Nullpunkt der Celsius-Skala mit Raumwärme nichts zu tun hat.
         */
        public bool $zeroBased = true,
        /** Ein Hinweis unter der Zahl — etwa die Grenzwerte, ohne die sie nicht vergleichbar ist. */
        public ?string $note = null,
        public array $noteValues = [],
    ) {
    }

    public function isKnown(): bool
    {
        return null !== $this->value;
    }

    /**
     * Ob sich der Verlauf zeichnen lässt: Ein einzelner Punkt ist keine Linie.
     */
    public function hasCourse(): bool
    {
        return \count(DailyValue::numbers($this->points)) > 1;
    }

    /**
     * Der untere Rand der Zeichnung.
     */
    public function scaleLow(): float
    {
        $numbers = DailyValue::numbers($this->points);

        return $this->zeroBased || [] === $numbers ? 0.0 : floor(min($numbers));
    }

    /**
     * Der obere Rand der Zeichnung — immer über dem unteren, damit die Linie eine Höhe hat.
     */
    public function scaleHigh(): float
    {
        $numbers = DailyValue::numbers($this->points);
        $low = $this->scaleLow();

        return [] === $numbers ? $low + 1 : max($low + 1, ceil(max($numbers)));
    }
}
