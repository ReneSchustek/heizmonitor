<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein hinterlegtes Band im Verlauf — dort wurde geheizt.
 *
 * Es trägt seine Höhe selbst. Bei Messpunkten steht das Band über die volle Höhe: Die
 * Frage ist, *ob* zu dieser Minute geheizt wurde. Bei Tageswerten ist das die falsche
 * Auskunft — fünfzehn Wintertage nebeneinander ergäben einen durchgehenden Block, der die
 * Linien darunter verdeckt und nichts aussagt. Dort ist der Anteil des Tages die
 * Auskunft, und der steht in der Höhe.
 */
final readonly class ChartBand
{
    /**
     * @param ?float $share der Anteil des Tages, an dem geheizt wurde — `null`, wo das Band
     *                      einen einzelnen Heizzeitraum zeigt und keinen Tag zusammenfasst
     */
    public function __construct(
        public float $x,
        public float $width,
        public float $y,
        public float $height,
        public ?float $share = null,
    ) {
    }
}
