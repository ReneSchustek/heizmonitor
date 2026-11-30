<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Was die laufende Periode voraussichtlich kostet — oder warum sich das nicht sagen lässt.
 *
 * Ohne vollständige Kostenstruktur der Vorperiode entfällt sie. Fehlen die Grundkosten,
 * fehlt einer Kostenart ihr Verteilerschlüssel oder steht eine Position ohne Zuordnung da,
 * wird nicht gerechnet: Eine Kostenprognose auf halber Grundlage sieht genauso überzeugend
 * aus wie eine belastbare, und sie landet in einem Gespräch mit dem Abrechner.
 *
 * Grundkosten werden nicht hochgerechnet. Sie fallen an, ob geheizt wird oder nicht;
 * sie mit dem Verbrauch zu skalieren wäre der häufigste Rechenfehler in dieser Sache.
 */
final readonly class CostForecast
{
    private function __construct(
        public ?Money $lowest,
        public ?Money $highest,
        /** Der unveränderte Grundkostenanteil der Vorperiode. */
        public ?Money $baseCosts,
        /** Der verbrauchsabhängige Anteil der Vorperiode, vor der Skalierung. */
        public ?Money $previousConsumptionCosts,
        /** Der Übersetzungsschlüssel des Grundes, wenn nicht gerechnet wird. */
        public ?string $refusal,
    ) {
    }

    public static function refused(string $reason): self
    {
        return new self(null, null, null, null, $reason);
    }

    public static function between(Money $lowest, Money $highest, Money $baseCosts, Money $previousConsumptionCosts): self
    {
        return new self($lowest, $highest, $baseCosts, $previousConsumptionCosts, null);
    }

    public function isAvailable(): bool
    {
        return $this->lowest instanceof Money;
    }

    /**
     * Ob die Verfahren zu verschiedenen Beträgen führen — dann ist die Spannweite die
     * Aussage und kein Einzelbetrag.
     */
    public function spans(): bool
    {
        return $this->lowest instanceof Money
            && $this->highest instanceof Money
            && 0 !== $this->lowest->compareTo($this->highest);
    }
}
