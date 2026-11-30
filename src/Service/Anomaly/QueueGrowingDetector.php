<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\Service\Operations\QueueCheck;
use App\ValueObject\AnomalyInput;

/**
 * Die Warteschlange wächst oder etwas liegt im Fehlerkorb.
 *
 * Eine wachsende Schlange ist der Beweis, dass der Verbraucher steht. Die Anwendung
 * nimmt weiter Aufträge an; nur bearbeitet sie niemand mehr.
 */
final readonly class QueueGrowingDetector implements AnomalyDetector
{
    use WatchesOperations;

    public function __construct(
        private QueueCheck $check,
    ) {
    }

    public function kind(): AnomalyKind
    {
        return AnomalyKind::QueueGrowing;
    }

    public function detect(AnomalyInput $input): array
    {
        return $this->observationsFor($this->check, $input);
    }
}
