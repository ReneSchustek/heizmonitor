<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Heizbedarf gegen Heizdauer, ein Punkt je Tag.
 *
 * Das Bild trennt kaltes Wetter von auffälligem Verhalten. Liegen die Tage auf einer
 * Linie, folgt die Heizung dem Wetter. Ein Punkt weit oberhalb ist ein Tag, an dem lange
 * geheizt wurde, ohne dass es draußen kalt war — die Anwendung zeigt ihn und behauptet
 * keinen Grund dafür.
 *
 * Ein Tag ohne Wetterwert erscheint nicht. Bei null eingezeichnet behauptete er einen
 * milden Tag, der nie gemessen wurde.
 */
final readonly class ActivityScatter
{
    /**
     * @param list<ScatterDot> $dots
     */
    public function __construct(
        public array $dots = [],
        public float $highestDegreeDays = 0.0,
        public float $highestHours = 0.0,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->dots;
    }
}
