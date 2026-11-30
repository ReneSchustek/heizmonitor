<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Tag im Streudiagramm: sein Heizbedarf gegen seine Heizdauer.
 *
 * `x` und `y` sind bereits auf das Zeichenraster gerechnet — die Vorlage soll zeichnen und
 * nicht rechnen.
 */
final readonly class ScatterDot
{
    public function __construct(
        public \DateTimeImmutable $day,
        public float $degreeDays,
        public float $hours,
        public float $x,
        public float $y,
    ) {
    }
}
