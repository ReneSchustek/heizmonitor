<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Der Abrechnungsteil eines Raums: seine Erfassungsgeräte und ihre Entwicklung über die
 * Abrechnungsperioden.
 *
 * Auch der leere Fall ist eine Auskunft. Ein Raum ohne Erfassungsgerät sagt: Entweder
 * führt die Abrechnung hier keines, oder die Zuordnung fehlt noch. Beides gehört auf die
 * Seite und nicht in eine ausgelassene Kachel.
 *
 * Die Entwicklung ist dieselbe Zeile wie im Verbrauchsvergleich. Zwei Wege zu denselben
 * Zahlen ergäben irgendwann zwei Zahlen.
 */
final readonly class RoomBillingView
{
    /**
     * @param positive-int $reference die Bezugsdauer der normierten Menge in Tagen
     */
    public function __construct(
        public RoomDevices $devices,
        public ConsumptionRow $consumption,
        public int $reference,
    ) {
    }

    public function hasDevices(): bool
    {
        return !$this->devices->isEmpty();
    }

    public function hasConsumption(): bool
    {
        return $this->consumption->hasValues();
    }
}
