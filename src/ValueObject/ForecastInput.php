<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;
use App\Entity\Room;

/**
 * Was ein Hochrechnungsverfahren zur Verfügung hat.
 *
 * Die Zwischenablesung braucht ihren Stichtag. Ohne ihn ist nicht zu sagen, welchen
 * Teil der Periode der Wert abdeckt; eine Hochrechnung, die „heute" unterstellt, während
 * der Stand von vor zwei Monaten ist, liefert eine Zahl, die niemand nachrechnen kann. Ein
 * Verfahren, das den Stichtag braucht und keinen bekommt, wird nicht angeboten.
 *
 * Die Heizgradtage bleiben leer, solange keine Wetterdaten vorliegen. Die beiden
 * witterungsabhängigen Verfahren werden dann nicht angeboten; ein Ersatzwert wäre eine
 * erfundene Grundlage.
 */
final readonly class ForecastInput
{
    /**
     * @param ?Quantity            $soFar      der bisher abgelesene Verbrauch
     * @param ?\DateTimeImmutable  $recordedOn der Tag, auf den sich dieser Wert bezieht
     * @param list<ConsumptionCell> $history   abgeschlossene Perioden, chronologisch
     * @param ?float               $degreeDayShare Anteil der Heizgradtage bis zum Stichtag
     * @param ?float               $weatherRatio   Heizgradtage dieser gegen die der letzten gemessenen Periode
     */
    public function __construct(
        public BillingPeriod $period,
        public ?Room $room = null,
        public ?Quantity $soFar = null,
        public ?\DateTimeImmutable $recordedOn = null,
        public array $history = [],
        public ?float $degreeDayShare = null,
        public ?float $weatherRatio = null,
    ) {
    }

    /**
     * @return positive-int
     */
    public function totalDays(): int
    {
        return max($this->period->days(), 1);
    }

    /**
     * Wie viele Tage der Periode der Zwischenstand abdeckt — der Stichtag zählt mit.
     *
     * @return positive-int|null
     */
    public function elapsedDays(): ?int
    {
        $recorded = $this->recordedOn;

        if (!$recorded instanceof \DateTimeImmutable) {
            return null;
        }

        $start = $this->period->getStartsOn();

        if ($recorded < $start) {
            return null;
        }

        // Der Stichtag zählt mit, und früher als der Beginn liegt er nach der Prüfung oben
        // nicht — es ist also immer mindestens ein Tag abgedeckt.
        return max(min((int) $start->diff($recorded)->days + 1, $this->totalDays()), 1);
    }

    public function remainingDays(): ?int
    {
        $elapsed = $this->elapsedDays();

        return null === $elapsed ? null : $this->totalDays() - $elapsed;
    }

    /**
     * Der Anteil der Periode, den der Zwischenstand abdeckt, zwischen 0 und 1.
     */
    public function elapsedShare(): ?float
    {
        $elapsed = $this->elapsedDays();

        return null === $elapsed ? null : $elapsed / $this->totalDays();
    }

    /**
     * Ob ein brauchbarer Zwischenstand vorliegt: ein Wert, ein Stichtag und mindestens ein
     * abgedeckter Tag.
     */
    public function hasInterimReading(): bool
    {
        return $this->soFar instanceof Quantity && ($this->elapsedDays() ?? 0) > 0;
    }

    /**
     * Die abgeschlossenen Perioden mit Wert — die Stützpunkte der Verfahren, die zurückschauen.
     *
     * @return list<ConsumptionCell>
     */
    public function measuredHistory(): array
    {
        return array_values(array_filter($this->history, static fn (ConsumptionCell $cell): bool => $cell->isMeasured()));
    }

    /**
     * Der mittlere Tagesverbrauch der abgeschlossenen Perioden.
     *
     * Gewichtet nach Länge: Eine kurze Periode zählt weniger als eine ganze. Ungewichtet
     * hätte ein abgebrochenes Abrechnungsjahr dasselbe Gewicht wie ein volles.
     */
    public function historicalDailyAverage(): ?Quantity
    {
        $total = null;
        $days = 0;

        foreach ($this->measuredHistory() as $cell) {
            \assert($cell->total instanceof Quantity);
            $total = null === $total ? $cell->total : $total->plus($cell->total);
            $days += $cell->days();
        }

        return null === $total || $days < 1 ? null : $total->scaledTo($days, 1);
    }
}
