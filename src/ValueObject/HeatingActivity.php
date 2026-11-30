<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\Room;

/**
 * Die eigene Messung eines Raums über eine Abrechnungsperiode.
 *
 * Heizaktivität ist kein Verbrauch. Sie ist eine Kennzahl aus Heizintervallen — Dauer,
 * Anteil, Ventilöffnung. Sie lässt sich nicht in Verbrauchseinheiten umrechnen, in keiner
 * Richtung und auch nicht als Zwischenwert.
 *
 * Die Abdeckung gehört zur Zahl. Eine Heizaktivität aus 40 % Abdeckung ist keine
 * Jahreskennzahl. Ohne die Zahl daneben sieht man den Unterschied nie — und zieht aus einer
 * halben Messung einen ganzen Schluss.
 *
 * Die Fassung des Verfahrens wird mitgeführt. Ändert sich die Intervallerkennung, ist
 * ein alter Vergleich nach altem Verfahren entstanden, und das muss ihm anzusehen sein.
 */
final readonly class HeatingActivity
{
    /**
     * @param int          $daysWithData Tage der Periode, für die Messwerte vorliegen
     * @param list<string> $algorithms   die beteiligten Fassungen der Erkennung
     */
    public function __construct(
        public Room $room,
        public BillingPeriod $period,
        public int $seconds = 0,
        public ?float $valveAverage = null,
        public int $daysWithData = 0,
        public array $algorithms = [],
    ) {
    }

    public function hours(): float
    {
        return $this->seconds / 3600;
    }

    /**
     * Der Anteil der Periode, in dem geheizt wurde, zwischen 0 und 1.
     */
    public function share(): float
    {
        $seconds = $this->period->days() * 86400;

        return $seconds > 0 ? min(1.0, $this->seconds / $seconds) : 0.0;
    }

    /**
     * Wie viel der Periode durch Tage mit Messwerten belegt ist, zwischen 0 und 1.
     */
    public function coverage(): float
    {
        return min(1.0, $this->daysWithData / max($this->period->days(), 1));
    }

    public function isEmpty(): bool
    {
        return 0 === $this->daysWithData;
    }

    /**
     * Ob mehr als eine Fassung der Erkennung beigetragen hat.
     */
    public function isMixed(): bool
    {
        return \count($this->algorithms) > 1;
    }
}
