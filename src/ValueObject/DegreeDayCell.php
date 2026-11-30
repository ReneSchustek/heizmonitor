<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;

/**
 * Verbrauch und Heizgradtage einer Abrechnungsperiode, nebeneinander.
 *
 * Verbrauch je Heizgradtag ist die Zahl, die einen kalten von einem verschwenderischen
 * Winter unterscheidet. Ein höherer Verbrauch in einem kälteren Jahr ist keine Auffälligkeit;
 * derselbe Verbrauch je Heizgradtag über die Jahre auch nicht.
 *
 * Ohne vollständige Wetterreihe entsteht sie nicht. Heizgradtage aus zweihundert von
 * dreihundertfünfundsechzig Tagen sähen aus wie eine Jahressumme; der Quotient daraus wäre
 * eine Zahl, die niemand nachrechnen kann.
 */
final readonly class DegreeDayCell
{
    public function __construct(
        public BillingPeriod $period,
        public WeatherSummary $weather,
        /** Der abgerechnete Verbrauch — oder nichts, wenn nichts gemessen wurde. */
        public ?Quantity $consumption,
    ) {
    }

    public function hasWeather(): bool
    {
        return !$this->weather->isEmpty();
    }

    /**
     * Der Verbrauch je Heizgradtag.
     */
    public function perDegreeDay(): ?Quantity
    {
        $degreeDays = $this->weather->degreeDays();

        if (!$this->consumption instanceof Quantity || !$this->weather->isComplete() || $degreeDays <= 0.0) {
            return null;
        }

        // Auf Hundertstel Gradtage gerechnet: `scaledTo` nimmt ganze Zahlen, und ein
        // Gleitkommafaktor brächte die Drift zurück, gegen die `Quantity` antritt.
        return $this->consumption->scaledTo(max((int) round($degreeDays * 100), 1), 100);
    }
}
