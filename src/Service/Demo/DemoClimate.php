<?php

declare(strict_types=1);

namespace App\Service\Demo;

/**
 * Das Wetter des Demo-Bestands.
 *
 * Ein Jahresverlauf und ein Tagesgang, kein Rauschen. Zufallszahlen ohne Zusammenhang
 * sähen auf einem Diagramm aus wie ein Zittern; an ihnen ließe sich weder eine
 * Gradtagzahl noch ein Zusammenhang zwischen Kälte und Heizdauer erproben.
 *
 * Die Abweichung hängt am Startwert und am Tag, nicht an einer laufenden Zufallsquelle.
 * So liefert derselbe Startwert denselben Verlauf, ganz gleich, in welcher Reihenfolge
 * gefragt wird — und ein zweiter Lauf lässt sich Zahl für Zahl gegen den ersten halten.
 */
final readonly class DemoClimate
{
    /** Die mittlere Jahrestemperatur in Grad Celsius. */
    private const float YEAR_MEAN = 10.5;

    /** Wie weit der Jahresgang nach oben und unten ausschlägt: von 1 bis 20 Grad. */
    private const float YEAR_SWING = 9.5;

    /** Der kälteste Tag des Jahres — der zwanzigste Januar. */
    private const int COLDEST_DAY = 20;

    /** Wie weit ein Tag zwischen Nacht und Nachmittag ausschlägt. */
    private const float DAY_SWING = 4.0;

    /** Die wärmste Stunde des Tages. */
    private const float WARMEST_HOUR = 15.0;

    /** Wie weit ein einzelner Tag vom Jahresgang abweichen darf. */
    private const float WEATHER_SWING = 3.0;

    /** Die Periodenlänge des Tagesgangs. */
    private const float HOURS_PER_DAY = 24.0;

    /** Die Periodenlänge des Jahresgangs. */
    private const float DAYS_PER_YEAR = 365.0;

    /**
     * Die Außentemperatur zu einem Zeitpunkt.
     */
    public function at(\DateTimeImmutable $moment, int $seed): float
    {
        $hour = (float) $moment->format('G') + (float) $moment->format('i') / 60.0;

        return $this->meanOf($moment, $seed)
            + self::DAY_SWING * cos(2 * \M_PI * ($hour - self::WARMEST_HOUR) / self::HOURS_PER_DAY);
    }

    /**
     * Das Tagesmittel — der Jahresgang samt der Abweichung dieses einen Tages.
     */
    public function meanOf(\DateTimeImmutable $day, int $seed): float
    {
        $ordinal = (float) $day->format('z');
        $season = self::YEAR_MEAN - self::YEAR_SWING * cos(2 * \M_PI * ($ordinal - self::COLDEST_DAY) / self::DAYS_PER_YEAR);

        return $season + self::WEATHER_SWING * $this->deviation($day, $seed);
    }

    /**
     * Tiefst-, Mittel- und Höchstwert eines Tages.
     *
     * @return array{minimum: float, mean: float, maximum: float}
     */
    public function dayOf(\DateTimeImmutable $day, int $seed): array
    {
        $mean = $this->meanOf($day, $seed);

        return [
            'minimum' => round($mean - self::DAY_SWING, 1),
            'mean' => round($mean, 1),
            'maximum' => round($mean + self::DAY_SWING, 1),
        ];
    }

    /**
     * Die Abweichung dieses Tages, zwischen -1 und 1.
     *
     * Sie entsteht aus Startwert und Datum und nicht aus einem laufenden Zufallsgenerator:
     * Nur so ist sie unabhängig davon, in welcher Reihenfolge gefragt wird.
     */
    private function deviation(\DateTimeImmutable $day, int $seed): float
    {
        $hash = crc32($seed.':'.$day->format('Y-m-d'));

        return ($hash % 2001) / 1000.0 - 1.0;
    }
}
