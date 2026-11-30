<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use App\ValueObject\RoomTile;

/**
 * Ein Raum, dessen gemessene Temperatur weit vom Sollwert abweicht.
 *
 * Verglichen wird mit dem eigenen Sollwert, nicht mit einer Wohlfühltemperatur. Wer
 * seinen Schlafraum auf 16 Grad stellt, bekommt bei 16 Grad keinen Hinweis; wer ihn auf 21
 * stellt und 15 misst, schon.
 *
 * Ohne Sollwert kein Vergleich. Ein Gerät, das keinen meldet, erzeugt hier nichts —
 * gegen eine erfundene Bezugstemperatur zu prüfen wäre ein Hinweis über nichts.
 *
 * Ein veralteter Messwert erzeugt keinen Befund. Dass es vor drei Stunden kalt war, ist
 * keine Auffälligkeit von jetzt; dafür gibt es die Regel über fehlende Messwerte.
 */
final readonly class TemperatureOutOfRangeDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::TemperatureOutOfRange;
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
        $measured = $tile->temperature;
        $target = $this->targetOf($tile);

        if (null === $measured || null === $target || $tile->stale) {
            return null;
        }

        if (!$input->policy->allows($this->kind(), $tile->room)) {
            return null;
        }

        $threshold = $input->policy->thresholdFor($this->kind(), $tile->room);
        $deviation = abs($measured - $target);

        if ($deviation < $threshold) {
            return null;
        }

        return new AnomalyObservation(
            $this->kind(),
            $tile->measuredAt ?? $input->moment,
            [
                '%room%' => $tile->room->getName(),
                '%measured%' => number_format($measured, 1, ',', '.'),
                '%target%' => number_format($target, 1, ',', '.'),
                '%deviation%' => number_format($deviation, 1, ',', '.'),
                '%threshold%' => number_format($threshold, 1, ',', '.'),
            ],
            $tile->room,
        );
    }

    /**
     * Der Sollwert des Raums — nur, wenn sich die Geräte einig sind.
     *
     * Zwei Geräte mit verschiedenen Sollwerten in einem Raum sind für sich genommen ein
     * Befund; hier führten sie zu einem Hinweis über eine Abweichung von einem Sollwert, den
     * es so nicht gibt.
     */
    private function targetOf(RoomTile $tile): ?float
    {
        if ([] === $tile->targets || $tile->targetsDisagree()) {
            return null;
        }

        return $tile->targets[0]->value;
    }
}
