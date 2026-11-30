<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;

/**
 * Was die Simulation für einen Raum ergibt — oder warum sie für ihn nichts ergibt.
 *
 * Der Ausgangswert ist der gemessene Sollwert dieses Raums und keine Eingabe. Dürfte man
 * ihn frei wählen, stünden zwei erfundene Zustände nebeneinander; hier steht die eine
 * Seite fest, weil sie aus den eigenen Daten kommt.
 *
 * Beide Zahlen sind Schätzungen und tragen ihre Bandbreite. Die Änderung dazwischen ist
 * deshalb ebenfalls eine Schätzung und nicht die Differenz zweier Messungen.
 */
final readonly class SimulationRoomResult
{
    private function __construct(
        public Room $room,
        public SimulationModel $model,
        public float $currentTarget = 0.0,
        public ?SimulationEstimate $current = null,
        public ?SimulationEstimate $simulated = null,
        public ?SimulationCurve $curve = null,
    ) {
    }

    public static function of(
        Room $room,
        SimulationModel $model,
        float $currentTarget,
        SimulationEstimate $current,
        SimulationEstimate $simulated,
    ): self {
        return new self($room, $model, $currentTarget, $current, $simulated, SimulationCurve::of($model));
    }

    /**
     * Ein Raum, für den das Verfahren nichts hergibt. Der Grund steht im Modell.
     */
    public static function refused(Room $room, SimulationModel $model): self
    {
        return new self($room, $model);
    }

    public function isAvailable(): bool
    {
        return $this->current instanceof SimulationEstimate && $this->simulated instanceof SimulationEstimate;
    }

    /**
     * Die geschätzte Änderung der Heizdauer in Stunden. Negativ heißt: weniger.
     */
    public function changeHours(): float
    {
        return $this->estimate(true)->hours - $this->estimate(false)->hours;
    }

    /**
     * Die geschätzte Heizdauer, heute oder simuliert.
     *
     * Ein Raum ohne Modell hat keine — er wird nirgends mitgezählt, und die Null hier
     * behauptet deshalb nichts.
     */
    public function estimate(bool $simulated): SimulationEstimate
    {
        return ($simulated ? $this->simulated : $this->current) ?? new SimulationEstimate(0.0, 0.0);
    }

    /**
     * Die Änderung in Prozent — oder nichts, wenn heute ohnehin nicht geheizt würde.
     *
     * Ohne Ausgangswert keine Prozentzahl. „Plus unendlich Prozent" ist keine Auskunft,
     * und hundert Prozent von null wären falsch.
     */
    public function changePercent(): ?float
    {
        $current = $this->estimate(false)->hours;

        return $current > 0.0 ? $this->changeHours() / $current * 100 : null;
    }

    /**
     * Ob dieser Sollwert innerhalb der beobachteten Spanne liegt — außerhalb schreibt die
     * Gerade fort, statt zu belegen.
     */
    public function isCovered(float $target): bool
    {
        return $this->isAvailable() && $this->model->covers($target);
    }
}
