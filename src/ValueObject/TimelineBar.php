<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\HeatingInterval;

/**
 * Ein Balken der Tageszeitleiste.
 *
 * Die Maße stehen in Minuten seit Mitternacht und nicht in Bildpunkten oder Prozent: Die
 * Anzeige entscheidet, wie breit ein Tag ist, nicht die Auswertung.
 */
final readonly class TimelineBar
{
    public function __construct(
        public HeatingInterval $interval,
        /** Minuten seit Beginn des Tages. */
        public int $offset,
        /** Länge in Minuten, innerhalb des Tages beschnitten. */
        public int $length,
    ) {
    }
}
