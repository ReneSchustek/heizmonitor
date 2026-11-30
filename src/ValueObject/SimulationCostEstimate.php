<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;

/**
 * Was die simulierte Änderung ungefähr ausmachen dürfte — oder warum sich das nicht sagen
 * lässt.
 *
 * Es gibt hier keinen Weg von Heizaktivität zu Verbrauchseinheiten. Was es
 * gibt, ist ein gemessenes Paar aus einer abgeschlossenen Periode: So viele Stunden wurde
 * geheizt, so viel standen an Verbrauchskosten auf der Abrechnung. Das Verhältnis der beiden
 * ist keine Umrechnung in Einheiten, sondern die Erfahrung dieses Haushalts.
 *
 * Ohne abgeschlossene Periode mit vollständiger Kostenstruktur entfällt die Angabe. Nicht
 * mit einem geschätzten Preis: Ein erfundener Preis mal einer geschätzten Stundenzahl ergibt
 * einen Betrag, der aussieht, als hätte ihn jemand ausgerechnet.
 *
 * Nie auf den Cent. Die Grenzen werden nach außen auf volle Währungseinheiten gelegt —
 * „zwischen 40 und 90 Euro" ist die ehrlichere Aussage als „62,47 Euro".
 */
final readonly class SimulationCostEstimate
{
    private function __construct(
        public ?string $refusal,
        public ?BillingPeriod $basis = null,
        public ?Money $basisCosts = null,
        public float $basisHours = 0.0,
        public ?Money $lower = null,
        public ?Money $upper = null,
        public bool $saves = false,
    ) {
    }

    public static function refused(string $reason): self
    {
        return new self($reason);
    }

    public static function of(BillingPeriod $basis, Money $basisCosts, float $basisHours, Money $lower, Money $upper, bool $saves): self
    {
        return new self(null, $basis, $basisCosts, $basisHours, $lower, $upper, $saves);
    }

    public function isAvailable(): bool
    {
        return null === $this->refusal;
    }

    /**
     * Ob die Bandbreite die Null einschließt — dann ist die ehrliche Auskunft „womöglich
     * nichts".
     */
    public function includesNothing(): bool
    {
        return $this->lower instanceof Money && $this->lower->isZero();
    }

    /**
     * Der Übersetzungsschlüssel der Richtung: Ersparnis oder Mehrkosten.
     */
    public function directionLabel(): string
    {
        return $this->saves ? 'simulation.cost.saved' : 'simulation.cost.added';
    }
}
