<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;

/**
 * Eine Abrechnungsperiode im Kostenverlauf.
 *
 * Der Preis je Verbrauchseinheit ist die eigentliche Zahl. Eine gestiegene Gesamtsumme
 * kann am eigenen Verhalten liegen; ein gestiegener Preis je Einheit liegt es nicht. Wer
 * beides nicht trennt, sucht die Ursache am falschen Ende.
 *
 * Ohne Ablesung gibt es keinen Preis je Einheit. Nicht null und keinen Strich — die
 * Zelle bleibt leer, und daneben steht, warum.
 */
final readonly class CostTrendEntry
{
    public function __construct(
        public BillingPeriod $period,
        public Money $costs,
        public PaymentSum $payments,
        /** Die abgerechneten Verbrauchseinheiten, oder nichts ohne Ablesung. */
        public ?Quantity $units,
        /** Der Anteil der Kosten, der am Verbrauch hängt; nur er ergibt einen Preis je Einheit. */
        public Money $consumptionCosts,
    ) {
    }

    public function balance(): Money
    {
        return $this->payments->total->minus($this->costs);
    }

    /**
     * Was eine Verbrauchseinheit in dieser Periode gekostet hat.
     *
     * Ohne Grundkosten: Die fielen auf weniger Einheiten, wenn jemand weniger heizt, und der
     * Preis stiege durch das eigene Verhalten.
     */
    public function pricePerUnit(): ?Money
    {
        if (!$this->units instanceof Quantity || $this->units->isZero() || $this->consumptionCosts->isZero()) {
            return null;
        }

        // Auf Tausendstel Einheiten gerechnet: `inRatio` nimmt ganze Zahlen, und ein
        // Gleitkommafaktor brächte die Drift zurück, gegen die `Money` antritt. Der Nullfall
        // ist oben schon ausgeschlossen; die Untergrenze hält nur den Typ.
        $thousandths = max((int) bcmul($this->units->amount, '1000', 0), 1);

        return $this->consumptionCosts->inRatio(1000, $thousandths);
    }
}
