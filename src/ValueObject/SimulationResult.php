<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Das Ergebnis einer Simulation — für alle gefragten Räume zusammen.
 *
 * Jede Zahl darin ist eine Schätzung, und die Anzeige sagt es an jedem einzelnen Wert.
 * Nicht als Fußnote: Eine Fußnote reist nicht mit, wenn jemand eine Zeile in ein Schreiben
 * kopiert.
 *
 * Teilergebnisse sind Teilergebnisse. Reicht die Datenlage für drei von fünf Räumen, dann
 * stehen drei Schätzungen da und zwei Erklärungen — und nicht eine Summe, die so tut, als
 * wäre sie vollständig.
 *
 * Nichts hiervon wird abgelegt. Das Ergebnis lebt für die Dauer einer Anzeige.
 */
final readonly class SimulationResult
{
    /**
     * @param list<SimulationRoomResult> $rooms
     * @param bool                       $assumedFromLastYear ob die Außentemperatur aus dem Vorjahr stammt
     * @param ?string                    $refusal             warum es gar kein Ergebnis gibt
     */
    private function __construct(
        public SimulationRequest $request,
        public array $rooms,
        public SimulationCostEstimate $costs,
        public float $assumedMean = 0.0,
        public float $degreeDays = 0.0,
        public bool $assumedFromLastYear = false,
        public ?string $refusal = null,
    ) {
    }

    /**
     * @param list<SimulationRoomResult> $rooms
     */
    public static function of(
        SimulationRequest $request,
        array $rooms,
        SimulationCostEstimate $costs,
        float $assumedMean,
        float $degreeDays,
        bool $assumedFromLastYear,
    ): self {
        return new self($request, $rooms, $costs, $assumedMean, $degreeDays, $assumedFromLastYear);
    }

    public static function refused(SimulationRequest $request, string $reason, SimulationCostEstimate $costs): self
    {
        return new self($request, [], $costs, refusal: $reason);
    }

    /**
     * Dasselbe Ergebnis mit der Kostenangabe daran.
     *
     * Die Kostenangabe braucht die zusammengefassten Stunden dieses Ergebnisses; sie lässt
     * sich deshalb nicht vor ihm bilden. Sie nachträglich zu setzen höbe die
     * Unveränderlichkeit auf — also entsteht ein zweites, vollständiges Ergebnis.
     */
    public function withCosts(SimulationCostEstimate $costs): self
    {
        return new self($this->request, $this->rooms, $costs, $this->assumedMean, $this->degreeDays, $this->assumedFromLastYear, $this->refusal);
    }

    public function isAvailable(): bool
    {
        return null === $this->refusal;
    }

    /**
     * Die Räume, für die es eine Schätzung gibt.
     *
     * @return list<SimulationRoomResult>
     */
    public function available(): array
    {
        return array_values(array_filter($this->rooms, static fn (SimulationRoomResult $room): bool => $room->isAvailable()));
    }

    /**
     * Die Räume, für die das Verfahren nichts hergibt — mit ihrem Grund.
     *
     * @return list<SimulationRoomResult>
     */
    public function withoutModel(): array
    {
        return array_values(array_filter($this->rooms, static fn (SimulationRoomResult $room): bool => !$room->isAvailable()));
    }

    public function isEmpty(): bool
    {
        return [] === $this->available();
    }

    /**
     * Die geschätzte Änderung aller auswertbaren Räume zusammen, in Stunden.
     */
    public function changeHours(): float
    {
        return array_sum(array_map(
            static fn (SimulationRoomResult $room): float => $room->changeHours(),
            $this->available(),
        ));
    }

    /**
     * Die geschätzte Heizdauer aller auswertbaren Räume, heute oder simuliert.
     */
    public function total(bool $simulated): SimulationEstimate
    {
        $hours = 0.0;
        $band = 0.0;

        foreach ($this->available() as $room) {
            $estimate = $room->estimate($simulated);
            $hours += $estimate->hours;
            // Die Bandbreiten werden addiert und nicht quadratisch verrechnet: Die Räume
            // eines Haushalts sind nicht unabhängig voneinander, und die vorsichtigere
            // Spanne ist die, die niemanden überrascht.
            $band += $estimate->band;
        }

        return new SimulationEstimate($hours, $band);
    }

    /**
     * Die Änderung aller auswertbaren Räume in Prozent — oder nichts ohne Ausgangswert.
     */
    public function changePercent(): ?float
    {
        $current = $this->total(false)->hours;

        return $current > 0.0 ? $this->changeHours() / $current * 100 : null;
    }

    public function savesTime(): bool
    {
        return $this->changeHours() < 0.0;
    }
}
