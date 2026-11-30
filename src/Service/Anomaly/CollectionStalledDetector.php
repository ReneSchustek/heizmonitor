<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\Service\Operations\CollectionCheck;
use App\ValueObject\AnomalyInput;

/**
 * Seit mehreren Takten kam kein Messwert mehr an.
 *
 * Der gefährlichste Zustand ist nicht der Absturz, sondern der stille Stillstand. Die
 * Oberfläche zeigt weiterhin die zuletzt gespeicherten Werte, und alles sieht in Ordnung
 * aus — die Lücke fällt erst auf, wenn sie gebraucht wird.
 */
final readonly class CollectionStalledDetector implements AnomalyDetector
{
    use WatchesOperations;

    public function __construct(
        private CollectionCheck $check,
    ) {
    }

    public function kind(): AnomalyKind
    {
        return AnomalyKind::CollectionStalled;
    }

    public function detect(AnomalyInput $input): array
    {
        return $this->observationsFor($this->check, $input);
    }
}
