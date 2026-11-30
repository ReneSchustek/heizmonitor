<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Punkt eines Verlaufs.
 *
 * `x` und `y` sind bereits auf das Zeichenraster gerechnet: Die Vorlage soll zeichnen und
 * nicht rechnen — und was sie nicht rechnet, kann sie nicht anders rechnen als die Tabelle
 * darunter.
 */
final readonly class ChartPoint
{
    public function __construct(
        public \DateTimeImmutable $moment,
        public float $value,
        public float $x,
        public float $y,
    ) {
    }
}
