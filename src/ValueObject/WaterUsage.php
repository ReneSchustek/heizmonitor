<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\MeterReading;
use App\Enum\MeterKind;

/**
 * Der Wasserverbrauch einer Abrechnungsperiode, je Wasserart.
 *
 * Warm und kalt bleiben getrennt. Beides sind Kubikmeter, und beides kostet
 * Verschiedenes: Warmwasser trägt die Erwärmung mit. In eine Zahl gezogen wäre der Vergleich
 * mit der Vorperiode wertlos, sobald sich das Verhältnis verschiebt.
 *
 * Tages- und Monatswerte sind Mittel und heißen auch so. Aus einer Periodenablesung
 * folgt kein Tagesverlauf; die Zahl sagt „so viel im Schnitt je Tag" und nicht „so viel
 * gestern".
 *
 * Mit der Heizung wird nichts verrechnet. Wasser hat eine eigene Größe, einen eigenen
 * Preis und eine eigene Abrechnung.
 */
final readonly class WaterUsage
{
    /**
     * @param list<MeterReading> $readings die Ablesungen, aus denen die Summe entstand
     */
    public function __construct(
        public BillingPeriod $period,
        public MeterKind $kind,
        public Quantity $total,
        public array $readings,
        public bool $estimated,
    ) {
    }

    /**
     * @return positive-int
     */
    public function days(): int
    {
        return max($this->period->days(), 1);
    }

    /**
     * Der mittlere Verbrauch je Tag.
     */
    public function perDay(): Quantity
    {
        return $this->total->scaledTo($this->days(), 1);
    }

    /**
     * Der mittlere Verbrauch je dreißig Tage — die Zahl, die man mit einer Monatsrechnung
     * vergleicht.
     */
    public function perMonth(): Quantity
    {
        return $this->total->scaledTo($this->days(), 30);
    }

    public function devices(): int
    {
        return \count($this->readings);
    }

    /**
     * Ob ein Zählerstand rückläufig ist — meist ein Gerätewechsel, immer eine Rückfrage.
     */
    public function hasDecliningReading(): bool
    {
        foreach ($this->readings as $reading) {
            if ($reading->isDeclining()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Die Veränderung gegenüber einer anderen Periode.
     *
     * Verglichen wird der Tageswert. Zwei verschieden lange Perioden roh
     * gegeneinanderzustellen ergäbe eine Veränderung, die nur die Länge abbildet.
     */
    public function changeFrom(?self $previous): Change
    {
        return new Change($previous?->perDay()->asNumber(), $this->perDay()->asNumber());
    }
}
