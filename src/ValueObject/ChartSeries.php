<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Eine Linie des Verlaufs — die Messwerte eines Geräts oder die Sollwerte, die es hielt.
 *
 * Lücken bleiben Lücken. Die Punkte sind in Abschnitte geteilt; zwischen zwei
 * Abschnitten wird nicht gezeichnet. Eine durchgezogene Linie über acht fehlende Stunden
 * behauptet Messwerte, die es nicht gibt.
 *
 * Ein gehaltener Wert wird als Treppe gezeichnet. Zwischen zwei Sollwerten wurde nichts
 * verstellt; eine Gerade dazwischen behauptete ein langsames Drehen am Regler.
 *
 * Unterscheidbar auch ohne Farbe. Jede Linie trägt eine Nummer; die Gestaltung macht
 * daraus ein eigenes Strichmuster. Wer Farben nicht unterscheidet, liest die Muster — und
 * wer gar nichts sieht, liest die Tabelle darunter.
 */
final readonly class ChartSeries
{
    /**
     * @param list<list<ChartPoint>> $segments  zusammenhängende Abschnitte ohne Lücke
     * @param bool                   $held      ob der Wert bis zur nächsten Meldung gilt
     * @param float                  $holdWidth wie weit ein gehaltener Wert über seinen
     *                                          letzten Punkt hinaus gilt, im Zeichenraster
     */
    public function __construct(
        public string $name,
        public string $kind,
        public int $number,
        public array $segments = [],
        public bool $held = false,
        public float $holdWidth = 0.0,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->segments;
    }

    /**
     * Alle Punkte hintereinander — für die Tabelle unter der Zeichnung.
     *
     * @return list<ChartPoint>
     */
    public function points(): array
    {
        return array_merge(...$this->segments);
    }

    /**
     * Die Abschnitte als Punktfolgen für die Zeichnung: je Abschnitt „x,y x,y …".
     *
     * Ein einzelner Punkt ist eine Punktfolge aus zwei gleichen Punkten. Ein `polyline`
     * mit einem Punkt zeichnet nichts; mit zwei gleichen und einem runden Abschluss wird
     * daraus der Punkt, der es ist. Eine Reihe, die im Zeitraum einmal gemeldet hat, steht
     * damit im Bild und nicht nur in der Legende.
     *
     * @return list<string>
     */
    public function paths(): array
    {
        return array_map($this->path(...), $this->segments);
    }

    /**
     * @param list<ChartPoint> $segment
     */
    private function path(array $segment): string
    {
        $corners = [];
        $previous = null;

        foreach ($segment as $point) {
            // Die Treppe: erst waagerecht bis zum neuen Zeitpunkt, dann senkrecht auf den
            // neuen Wert. Der Wert galt bis zu dem Augenblick, in dem er sich änderte.
            if ($this->held && null !== $previous) {
                $corners[] = \sprintf('%.2F,%.2F', $point->x, $previous->y);
            }

            $corners[] = \sprintf('%.2F,%.2F', $point->x, $point->y);
            $previous = $point;
        }

        if ($this->held && null !== $previous) {
            $corners[] = \sprintf('%.2F,%.2F', min(RoomChart::WIDTH, $previous->x + $this->holdWidth), $previous->y);
        }

        // Ein Abschnitt aus einem Punkt: derselbe Punkt zweimal, damit er zu sehen ist.
        return implode(' ', 1 === \count($corners) ? [$corners[0], $corners[0]] : $corners);
    }
}
