<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Enum\ChartResolution;

/**
 * Der Verlauf eines Raums für das Raster der Startseite.
 *
 * Eine kleine Zeichnung mit derselben Skala wie alle anderen. Der Zweck des Rasters ist
 * der Vergleich: Zwölf Kacheln, von denen jede ihre eigene Achse hat, sehen alle gleich aus
 * — und genau der Raum, der aus der Reihe fällt, fiele dann nicht mehr auf. Deshalb kommen
 * die Grenzen von außen und sind für alle Räume dieselben.
 *
 * Die Heizdauer steht je Tag daneben, nicht als eine Zahl für den ganzen Zeitraum: Eine
 * Woche mit einem einzigen langen Heiztag ist etwas anderes als eine mit sieben kurzen.
 */
final readonly class RoomCourse
{
    /**
     * @param list<ChartSeries> $series   Ist und Soll
     * @param list<DailyValue>  $heating  Heizstunden je Tag; `null` an einem Tag ohne Messung
     */
    public function __construct(
        public Room $room,
        public ChartResolution $resolution,
        public array $series = [],
        public array $heating = [],
        /** Wie gut der Zeitraum mit Messungen belegt ist, zwischen 0 und 1. */
        public float $coverage = 0.0,
    ) {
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
     * Die Heizstunden des ganzen Zeitraums — die Summe der bekannten Tage.
     */
    public function heatingHours(): float
    {
        return round(array_sum(DailyValue::numbers($this->heating)), 1);
    }

    /**
     * Ob dem Zeitraum Tage fehlen. Dann ist jede Summe darunter eine Teilsumme.
     */
    public function hasGaps(): bool
    {
        foreach ($this->heating as $day) {
            if (!$day->isKnown()) {
                return true;
            }
        }

        return false;
    }
}
