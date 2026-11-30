<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Was die Heizintervalle eines Raums über einen Zeitraum hergeben.
 *
 * Eine Stelle, zwei Leser. Die Temperaturanalyse braucht die Heizdauer, die
 * Gegenüberstellung zusätzlich Ventilöffnung und Verfahrensfassung. Zwei Abfragen dafür
 * ergäben zwei Heizdauern, die sich irgendwann unterscheiden.
 *
 * Die Fassung des Verfahrens wird mitgeführt. Intervalle sind abgeleitet, nicht
 * gemessen; ändert sich die Erkennung, ist ein alter Vergleich nach altem Verfahren
 * entstanden — und das muss ihm anzusehen sein.
 */
final readonly class IntervalSummary
{
    /**
     * @param list<string> $algorithms die Fassungen der Erkennung, die zu diesem Zeitraum
     *                                 beigetragen haben
     */
    public function __construct(
        public int $seconds = 0,
        public ?float $valveAverage = null,
        public array $algorithms = [],
    ) {
    }
}
