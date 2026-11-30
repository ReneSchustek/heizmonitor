<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Stützpunkt, fertig auf das Zeichenraster gerechnet.
 *
 * `x` und `y` stehen schon im Raster: Die Vorlage soll zeichnen und nicht rechnen — und was
 * sie nicht rechnet, kann sie nicht anders rechnen als die Tabelle darunter.
 */
final readonly class SimulationDot
{
    public function __construct(
        public float $x,
        public float $y,
        public float $target,
        public float $rate,
        public \DateTimeImmutable $day,
    ) {
    }
}
