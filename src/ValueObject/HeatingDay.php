<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\HeatingInterval;
use App\Entity\Room;

/**
 * Ein Tag Heizbetrieb in einem Raum.
 *
 * Gezählt wird die Zeit, in der im Raum geheizt wurde. Heizen zwei Geräte gleichzeitig,
 * zählt diese Zeit einmal; die Summe je Gerät ergäbe Tage mit mehr als 24 Stunden.
 *
 * Gezählt wird der Anteil am Tag, nicht die ganze Dauer. Ein Intervall von 23:40 bis
 * 00:30 gehört zwanzig Minuten zum einen und dreißig zum anderen Tag. Wer die ganze Dauer
 * beiden Tagen zuschlüge, käme auf mehr Heizzeit, als der Tag Stunden hat.
 *
 * Ein laufendes Intervall reicht bis jetzt und nicht bis Mitternacht. Alles andere
 * behauptete Heizzeit, die noch nicht stattgefunden hat.
 */
final readonly class HeatingDay
{
    /** Breite der Zeitleiste: die Minuten eines gewöhnlichen Tages. */
    private const int MINUTES_PER_DAY = 1440;

    /**
     * @param list<HeatingInterval> $intervals
     */
    public function __construct(
        public Room $room,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        public \DateTimeImmutable $now,
        public array $intervals = [],
    ) {
    }

    /**
     * Die Heizdauer dieses Tages in Sekunden.
     */
    public function seconds(): int
    {
        $spans = array_map(
            fn (HeatingInterval $interval): array => [
                $this->startOf($interval)->getTimestamp(),
                $this->endOf($interval)->getTimestamp(),
            ],
            $this->intervals,
        );
        sort($spans);

        $seconds = 0;
        $reach = \PHP_INT_MIN;

        foreach ($spans as [$start, $end]) {
            // Gezählt wird nur, was über das bisher Erfasste hinausreicht.
            $seconds += max(0, $end - max($start, $reach));
            $reach = max($reach, $end);
        }

        return $seconds;
    }

    /**
     * @return list<TimelineBar>
     */
    public function bars(): array
    {
        $bars = [];

        // Die Zeitleiste ist immer 1440 Einheiten breit, der Tag nicht: Bei der Umstellung auf
        // Winterzeit hat er 25 Stunden. Umgerechnet auf seine wirkliche Länge verliert ein
        // Intervall am späten Abend nichts von seiner Breite.
        $scale = self::MINUTES_PER_DAY / max(1, intdiv($this->until->getTimestamp() - $this->from->getTimestamp(), 60));

        foreach ($this->intervals as $interval) {
            $offset = (int) round(($this->startOf($interval)->getTimestamp() - $this->from->getTimestamp()) / 60 * $scale);
            $length = (int) round(($this->endOf($interval)->getTimestamp() - $this->startOf($interval)->getTimestamp()) / 60 * $scale);
            $offset = max(0, min($offset, self::MINUTES_PER_DAY - 1));

            // Ein Balken ohne Breite wäre unsichtbar: Ein Intervall von zwei Minuten soll
            // man sehen, auch wenn es schmal ist.
            $bars[] = new TimelineBar($interval, $offset, max(1, min($length, self::MINUTES_PER_DAY - $offset)));
        }

        return $bars;
    }

    public function hasInterruption(): bool
    {
        foreach ($this->intervals as $interval) {
            if ($interval->isInterrupted()) {
                return true;
            }
        }

        return false;
    }

    public function isEmpty(): bool
    {
        return [] === $this->intervals;
    }

    /**
     * Der Beginn innerhalb dieses Tages: entweder der wirkliche oder Mitternacht.
     */
    private function startOf(HeatingInterval $interval): \DateTimeImmutable
    {
        return max($interval->getStartedAt(), $this->from);
    }

    /**
     * Das Ende innerhalb dieses Tages. Ein laufendes Intervall endet für die Rechnung
     * jetzt — nicht am Ende des Tages, der noch nicht vorbei ist.
     */
    private function endOf(HeatingInterval $interval): \DateTimeImmutable
    {
        return min($interval->getEndedAt() ?? $this->now, $this->until);
    }
}
