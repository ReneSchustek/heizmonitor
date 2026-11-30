<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use App\ValueObject\RoomTile;

/**
 * Ein Raum, für den seit Längerem kein Messwert mehr eintraf.
 *
 * Eine Lücke entwertet jede Auswertung darüber. Ein Mittelwert über einen Tag, an dem
 * acht Stunden fehlen, ist kein Tagesmittel — und sieht doch aus wie eines.
 *
 * Ein Raum ohne Gerät hat keine Lücke. Er wird nicht gemessen; das ist etwas anderes als
 * ein Ausfall und wird nicht als solcher gemeldet.
 */
final readonly class MissingMeasurementsDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::MissingMeasurements;
    }

    public function detect(AnomalyInput $input): array
    {
        $found = [];

        foreach ($input->tiles as $tile) {
            $observation = $this->check($input, $tile);

            if ($observation instanceof AnomalyObservation) {
                $found[] = $observation;
            }
        }

        return $found;
    }

    private function check(AnomalyInput $input, RoomTile $tile): ?AnomalyObservation
    {
        $measured = $tile->measuredAt;

        if (0 === $tile->devices || !$measured instanceof \DateTimeImmutable) {
            return null;
        }

        if (!$input->policy->allows($this->kind(), $tile->room)) {
            return null;
        }

        $threshold = $input->policy->thresholdFor($this->kind(), $tile->room);
        $minutes = ($input->moment->getTimestamp() - $measured->getTimestamp()) / 60;

        if ($minutes < $threshold) {
            return null;
        }

        return new AnomalyObservation(
            $this->kind(),
            $measured,
            [
                '%room%' => $tile->room->getName(),
                '%minutes%' => (string) (int) round($minutes),
                '%threshold%' => (string) (int) round($threshold),
            ],
            $tile->room,
        );
    }
}
