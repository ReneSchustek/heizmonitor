<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Was bei der Übernahme aus den Geräteblöcken einer Abrechnung entstanden ist.
 *
 * Übergangene Ablesungen werden gezählt und nicht verschwiegen. Lag für ein Gerät in
 * dieser Periode schon eine Ablesung vor, entsteht keine zweite — und wer die Abrechnung
 * übernimmt, erfährt, dass ein Teil nicht angekommen ist.
 */
final readonly class ReadingAdoptionReport
{
    public function __construct(
        public int $devicesCreated = 0,
        public int $readingsCreated = 0,
        public int $readingsSkipped = 0,
    ) {
    }
}
