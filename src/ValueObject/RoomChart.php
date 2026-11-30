<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\ControlCommandGroup;
use App\Entity\HeatingInterval;
use App\Enum\ChartResolution;

/**
 * Der Verlauf eines Raums über einen Zeitraum.
 *
 * Ist, Soll und Heizintervalle in einer Darstellung. Erst der Zusammenhang ergibt die
 * Aussage: wann die Heizung lief und was sie bewirkt hat. Drei getrennte Bilder
 * nebeneinander beantworten die Frage nicht.
 *
 * Das Zeichenraster ist 1000 breit und 100 hoch. Die Anzeige entscheidet über die Größe;
 * die Auswertung rechnet in ihrem eigenen Maß.
 */
final readonly class RoomChart
{
    /** Breite des Zeichenrasters, gleich dem `viewBox` der Vorlagen. */
    public const float WIDTH = 1000.0;

    /** Höhe des Zeichenrasters, gleich dem `viewBox` der Vorlagen. */
    public const float HEIGHT = 100.0;

    /**
     * @param list<ChartSeries>        $series
     * @param list<HeatingInterval>    $intervals
     * @param list<ControlCommandGroup> $actions Steueraktionen im Zeitraum
     */
    public function __construct(
        public AnalysisPeriod $period,
        public ChartResolution $resolution,
        public array $series = [],
        public array $intervals = [],
        public ?float $lowest = null,
        public ?float $highest = null,
        public array $actions = [],
    ) {
    }

    /**
     * Die Markierungen der Steueraktionen auf der Zeitachse.
     *
     * Sie beantworten die Frage „warum ist die Kurve hier gesprungen" ohne Nachschlagen.
     * Genau diese Frage stellt sich beim Vergleich mit einer Abrechnung.
     *
     * @return list<array{x: float, action: ControlCommandGroup}>
     */
    public function marks(): array
    {
        $marks = [];
        $seconds = max(1, $this->period->seconds());

        foreach ($this->actions as $action) {
            $offset = $action->getCreatedAt()->getTimestamp() - $this->period->from->getTimestamp();
            $marks[] = ['x' => max(0.0, $offset / $seconds * self::WIDTH), 'action' => $action];
        }

        return $marks;
    }

    public function isEmpty(): bool
    {
        foreach ($this->series as $series) {
            if (!$series->isEmpty()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Die Bänder der Heizintervalle im Hintergrund, auf den Zeitraum beschnitten.
     *
     * Bei Tageswerten steht der Anteil des Tages und nicht das Ob. Über fünfzehn
     * Wintertage wäre jedes Band über die volle Höhe ein durchgehender Block: Er verdeckt
     * die Linien darunter und sagt nichts, was die Linien nicht schon sagen.
     *
     * @return list<ChartBand>
     */
    public function bars(\DateTimeImmutable $now): array
    {
        return ChartResolution::Daily === $this->resolution
            ? $this->shares($now)
            : $this->spans($now);
    }

    /**
     * Ein Band je Heizintervall, über die volle Höhe.
     *
     * @return list<ChartBand>
     */
    private function spans(\DateTimeImmutable $now): array
    {
        $bands = [];
        $seconds = max(1, $this->period->seconds());

        foreach ($this->intervals as $interval) {
            $from = max($interval->getStartedAt(), $this->period->from);
            $until = min($interval->getEndedAt() ?? $now, $this->period->until);
            $x = ($from->getTimestamp() - $this->period->from->getTimestamp()) / $seconds * self::WIDTH;
            $width = ($until->getTimestamp() - $from->getTimestamp()) / $seconds * self::WIDTH;

            // Ein Band ohne Breite wäre unsichtbar: Ein kurzes Intervall soll man sehen.
            $bands[] = new ChartBand(max(0.0, $x), max(1.0, $width), 0.0, self::HEIGHT);
        }

        return $bands;
    }

    /**
     * Ein Band je geheiztem Tag, so hoch wie der Anteil des Tages.
     *
     * @return list<ChartBand>
     */
    private function shares(\DateTimeImmutable $now): array
    {
        $seconds = max(1, $this->period->seconds());
        $bands = [];

        foreach ($this->heatedSeconds($now) as $day) {
            $start = $day['start'];
            $length = max(1, $start->modify('+1 day')->getTimestamp() - $start->getTimestamp());
            $share = min(1.0, $day['seconds'] / $length);
            $height = $share * self::HEIGHT;

            $bands[] = new ChartBand(
                max(0.0, ($start->getTimestamp() - $this->period->from->getTimestamp()) / $seconds * self::WIDTH),
                $length / $seconds * self::WIDTH,
                self::HEIGHT - $height,
                $height,
                $share,
            );
        }

        return $bands;
    }

    /**
     * Wie viele Sekunden an welchem Tag geheizt wurde — nur Tage, an denen es geschah.
     *
     * Ein Intervall über Mitternacht zählt an beiden Tagen mit dem Teil, der auf sie
     * entfällt. Es dem Starttag ganz zuzuschlagen, ergäbe einen Tag mit mehr Heizstunden,
     * als er Stunden hat.
     *
     * @return array<string, array{start: \DateTimeImmutable, seconds: int}>
     */
    private function heatedSeconds(\DateTimeImmutable $now): array
    {
        $heated = [];

        foreach ($this->intervals as $interval) {
            $from = max($interval->getStartedAt(), $this->period->from);
            $until = min($interval->getEndedAt() ?? $now, $this->period->until);

            for ($day = $from->setTime(0, 0); $day < $until; $day = $day->modify('+1 day')) {
                $overlap = min($until, $day->modify('+1 day'))->getTimestamp() - max($from, $day)->getTimestamp();
                $key = $day->format('Y-m-d');

                if ($overlap > 0) {
                    $heated[$key] = ['start' => $day, 'seconds' => ($heated[$key]['seconds'] ?? 0) + $overlap];
                }
            }
        }

        return $heated;
    }
}
