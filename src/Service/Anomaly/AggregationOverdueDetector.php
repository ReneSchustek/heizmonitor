<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\Service\Operations\AggregationCheck;
use App\ValueObject\AnomalyInput;

/**
 * Die Verdichtung ist im Rückstand.
 *
 * Ein wachsender Rückstand ist ein Vorbote. Rohdaten dürfen erst gelöscht werden, wenn
 * sie verdichtet sind; bleibt die Verdichtung stehen, wächst die Messwerttabelle, bis der
 * Platz knapp wird.
 */
final readonly class AggregationOverdueDetector implements AnomalyDetector
{
    use WatchesOperations;

    public function __construct(
        private AggregationCheck $check,
    ) {
    }

    public function kind(): AnomalyKind
    {
        return AnomalyKind::AggregationOverdue;
    }

    public function detect(AnomalyInput $input): array
    {
        return $this->observationsFor($this->check, $input);
    }
}
