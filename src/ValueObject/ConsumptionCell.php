<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\MeterReading;

/**
 * Was ein Raum in einer Abrechnungsperiode verbraucht hat — und was diese Zahl relativiert.
 *
 * Leer ist nicht null. Null bedeutet „nicht geheizt", leer bedeutet „nicht gemessen".
 * Ein Raum, der in dieser Periode kein Erfassungsgerät hatte, bekommt deshalb keine Null,
 * sondern gar keinen Wert — und daneben die Erklärung.
 *
 * Die Länge der Periode gehört zur Zahl. 313 Einheiten in elf Monaten gegen 643 in
 * zwölf ist kein Vergleich, solange die Dauer nicht danebensteht.
 *
 * Ein Schätzwert bleibt ein Schätzwert, auch im Prozentsatz. Wer aus einer Schätzung
 * eine Veränderung von 105 Prozent rechnet, bekommt eine Zahl, die überzeugender aussieht
 * als ihre Grundlage.
 */
final readonly class ConsumptionCell
{
    /**
     * @param ?Quantity          $total      der Verbrauch, oder nichts, wenn nichts gemessen wurde
     * @param ?Quantity          $normalised derselbe Wert auf die Bezugsdauer gerechnet
     * @param list<MeterReading> $readings   die Ablesungen, aus denen die Summe entstand
     */
    public function __construct(
        public BillingPeriod $period,
        public ?Quantity $total,
        public ?Quantity $normalised,
        public array $readings,
        public bool $estimated,
        public bool $deviceChange,
    ) {
    }

    /**
     * Eine Periode, in der dieser Raum kein Erfassungsgerät hatte.
     */
    public static function unmeasured(BillingPeriod $period): self
    {
        return new self($period, null, null, [], false, false);
    }

    public function isMeasured(): bool
    {
        return $this->total instanceof Quantity;
    }

    public function days(): int
    {
        return $this->period->days();
    }

    public function devices(): int
    {
        return \count($this->readings);
    }

    /**
     * Die Veränderung gegenüber einer anderen Periode.
     *
     * Fehlt einer der beiden Werte, gibt es keine Veränderung. Eine fehlende Messung
     * gegen eine vorhandene zu rechnen ergäbe einen Rückgang auf null, den es nicht gab.
     */
    public function changeFrom(?self $previous): Change
    {
        return new Change(
            $previous?->total?->asNumber(),
            $this->total?->asNumber(),
        );
    }

    /**
     * Ob eine Veränderung gegenüber dieser Vorperiode auf einer Schätzung beruht.
     */
    public function changeIsEstimated(?self $previous): bool
    {
        return $this->estimated || true === $previous?->estimated;
    }
}
