<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Eine geschätzte Heizdauer in Stunden, mit ihrer Bandbreite.
 *
 * Die Bandbreite ist nicht Zierrat, sondern die halbe Aussage. „118 Stunden" liest sich
 * wie eine Messung; „zwischen 96 und 140 Stunden" sagt, was hier tatsächlich bekannt ist.
 *
 * Unter null gibt es nichts. Wo die Bandbreite rechnerisch ins Negative reichte, heißt
 * das nicht „minus zwölf Stunden geheizt", sondern schlicht: möglicherweise gar nicht.
 */
final readonly class SimulationEstimate
{
    public function __construct(
        public float $hours,
        public float $band,
    ) {
    }

    public function lowest(): float
    {
        return max(0.0, $this->hours - $this->band);
    }

    public function highest(): float
    {
        return $this->hours + $this->band;
    }
}
