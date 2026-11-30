<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Die Aufteilung der Kosten einer Periode auf die Räume — oder der Grund, warum sie entfällt.
 *
 * Aus Verbrauchseinheiten allein folgt kein Betrag. Dazu gehören die Kostensummen, der
 * Verteilerschlüssel und eine Bezugsgröße je Kostenart. Fehlt eines davon, wird nicht
 * geschätzt: Die Anwendung zeigt die Einheiten je Raum und sagt, welche Angabe fehlt.
 *
 * Die Rundungsdifferenz steht offen da. Prozentanteile auf Cent gerundet ergeben in der
 * Summe selten genau den Ausgangsbetrag. Sie stillschweigend auf den größten Raum zu buchen
 * wäre die verbreitete Art, eine Abweichung verschwinden zu lassen, die jemand nachrechnet.
 */
final readonly class CostSplit
{
    /**
     * @param list<RoomCostShare> $rooms
     * @param ?numeric-string     $totalArea
     * @param list<string>        $missingRooms Räume ohne die fehlende Angabe, beim Namen genannt
     */
    private function __construct(
        public array $rooms,
        public ?Money $baseCosts,
        public ?Money $consumptionCosts,
        public ?Quantity $totalUnits,
        public ?string $totalArea,
        public ?string $refusal,
        public array $missingRooms,
    ) {
    }

    /**
     * @param list<string> $missingRooms
     */
    public static function refused(string $reason, array $missingRooms = []): self
    {
        return new self([], null, null, null, null, $reason, $missingRooms);
    }

    /**
     * @param list<RoomCostShare> $rooms
     * @param ?numeric-string     $totalArea
     */
    public static function of(array $rooms, Money $baseCosts, Money $consumptionCosts, ?Quantity $totalUnits, ?string $totalArea): self
    {
        return new self($rooms, $baseCosts, $consumptionCosts, $totalUnits, $totalArea, null, []);
    }

    public function isAvailable(): bool
    {
        return null === $this->refusal;
    }

    public function total(): ?Money
    {
        return $this->baseCosts instanceof Money && $this->consumptionCosts instanceof Money
            ? $this->baseCosts->plus($this->consumptionCosts)
            : null;
    }

    /**
     * Was die gerundeten Raumbeträge gegenüber der Ausgangssumme ausmachen.
     */
    public function roundingDifference(): ?Money
    {
        $total = $this->total();

        if (!$total instanceof Money) {
            return null;
        }

        $sum = Money::zero($total->currency);

        foreach ($this->rooms as $share) {
            $sum = $sum->plus($share->total());
        }

        return $sum->minus($total);
    }
}
