<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;

/**
 * Was die eigene Wohnung an einer Abrechnungsperiode der Liegenschaft ausmacht.
 *
 * Der Anteil in Prozent ist die Zahl, an der eine Verschiebung sichtbar wird. Steigt der
 * eigene Anteil, während der Gesamtverbrauch gleich bleibt, hat sich etwas an der eigenen
 * Wohnung geändert — oder an der Verteilung. Beides ist eine Rückfrage wert; welches von
 * beidem es ist, sagt die Zahl nicht.
 *
 * Nur Summen. Was die anderen Parteien einzeln verbraucht haben, steht hier nicht und
 * wird nirgends gespeichert.
 */
final readonly class PropertyShare
{
    public function __construct(
        public BillingPeriod $period,
        public Money $propertyHeatingCosts,
        public Money $propertyWaterCosts,
        public Quantity $propertyUnits,
        /** Die eigenen Kosten dieser Periode. */
        public Money $ownCosts,
        /** Die eigenen Verbrauchseinheiten, oder nichts ohne Ablesung. */
        public ?Quantity $ownUnits,
    ) {
    }

    public function propertyCosts(): Money
    {
        return $this->propertyHeatingCosts->plus($this->propertyWaterCosts);
    }

    /**
     * Der eigene Kostenanteil in Prozent — oder nichts, wenn die Liegenschaft nichts kostete.
     */
    public function costShare(): ?float
    {
        $total = $this->propertyCosts();

        return $total->isZero() ? null : $this->ownCosts->asNumber() / $total->asNumber() * 100;
    }

    /**
     * Der eigene Verbrauchsanteil in Prozent.
     */
    public function unitShare(): ?float
    {
        if (!$this->ownUnits instanceof Quantity || $this->propertyUnits->isZero()) {
            return null;
        }

        return $this->ownUnits->asNumber() / $this->propertyUnits->asNumber() * 100;
    }
}
