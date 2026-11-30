<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;

/**
 * Was von den Kosten einer Periode auf einen Raum entfällt.
 *
 * Die Rechnung steht dabei, nicht nur ihr Ergebnis. Welcher Betrag, welcher Anteil,
 * welche Bezugsgröße — eine Kostenzahl ohne nachvollziehbare Rechnung hilft beim Prüfen
 * einer Abrechnung nicht, und genau dafür ist diese Anwendung da.
 *
 * Zwei Bezugsgrößen, weil es zwei Kostenarten gibt. Verbrauchskosten folgen den
 * abgelesenen Einheiten, Grundkosten der Wohnfläche. Beides über einen Kamm zu scheren wäre
 * die bequeme und falsche Rechnung.
 */
final readonly class RoomCostShare
{
    /**
     * @param ?numeric-string $area
     */
    public function __construct(
        public Room $room,
        /** Die abgelesenen Verbrauchseinheiten des Raums, oder nichts ohne Ablesung. */
        public ?Quantity $units,
        /** Der Anteil an den Verbrauchseinheiten der Einheit, in Tausendsteln. */
        public int $unitsPermille,
        /** Die Wohnfläche in Quadratmetern, als Zeichenkette wie an der Entität. */
        public ?string $area,
        /** Der Anteil an der Wohnfläche der Einheit, in Tausendsteln. */
        public int $areaPermille,
        public Money $consumptionCosts,
        public Money $baseCosts,
    ) {
    }

    public function total(): Money
    {
        return $this->consumptionCosts->plus($this->baseCosts);
    }

    public function unitsPercent(): float
    {
        return $this->unitsPermille / 10;
    }

    public function areaPercent(): float
    {
        return $this->areaPermille / 10;
    }
}
