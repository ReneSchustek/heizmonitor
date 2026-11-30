<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Raum des Demo-Bestands mit seinem thermischen Verhalten.
 *
 * Jeder Raum ist anders, und das ist der Zweck. Ein Bestand, in dem sechs Räume dasselbe
 * tun, zeigt keine Auswertung: Der Vergleich hätte nichts zu vergleichen, und ein
 * auffälliger Raum fiele nicht auf, weil alle gleich aussähen.
 *
 * `loss` ist der Wärmeverlust je Stunde und Kelvin Unterschied nach draußen — ein schlecht
 * gedämmter Raum verliert schneller. `gain` ist, wie viel Kelvin je Stunde der Heizkörper
 * bei voll geöffnetem Ventil einträgt.
 */
final readonly class DemoRoomProfile
{
    public function __construct(
        public string $name,
        public float $comfort,
        public float $setback,
        public float $loss,
        public float $gain,
        /** Ab dieser Stunde gilt die Komforttemperatur. */
        public int $wakes = 6,
        /** Ab dieser Stunde gilt die Absenkung. */
        public int $sleeps = 22,
    ) {
    }

    /**
     * Die Solltemperatur zu einer Stunde des Tages.
     */
    public function targetAt(int $hour): float
    {
        return $hour >= $this->wakes && $hour < $this->sleeps ? $this->comfort : $this->setback;
    }
}
