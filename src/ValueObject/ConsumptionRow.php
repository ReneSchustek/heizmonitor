<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Enum\ConsumptionTrend;

/**
 * Ein Raum über alle Abrechnungsperioden.
 *
 * Die Zeile rechnet nichts über die Perioden hinweg zusammen, was nicht zusammengehört.
 * Mittel und Trend entstehen ausschließlich aus den Perioden, für die es einen Wert gibt;
 * eine fehlende Messung geht nicht als Null ein.
 *
 * Der Trend ist eine Richtung, keine Vorhersage. Er vergleicht den letzten gemessenen
 * Wert mit dem ersten. Was die nächste Periode bringt, sagt er nicht — das wäre eine
 * Hochrechnung, und die wird als solche gekennzeichnet.
 */
final readonly class ConsumptionRow
{
    /**
     * Darunter ist die Bewegung Rauschen und keine Richtung.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const float STEADY = 2.0;

    /**
     * @param list<ConsumptionCell> $cells eine Zelle je Periode, chronologisch
     */
    public function __construct(
        public ?Room $room,
        public array $cells,
    ) {
    }

    public function isUnassigned(): bool
    {
        return !$this->room instanceof Room;
    }

    /**
     * Die gemessenen Zellen — die einzigen, mit denen sich rechnen lässt.
     *
     * @return list<ConsumptionCell>
     */
    public function measured(): array
    {
        return array_values(array_filter($this->cells, static fn (ConsumptionCell $cell): bool => $cell->isMeasured()));
    }

    public function hasValues(): bool
    {
        return [] !== $this->measured();
    }

    /**
     * Der jüngste gemessene Wert.
     */
    public function latest(): ?ConsumptionCell
    {
        $measured = $this->measured();

        return [] === $measured ? null : $measured[\count($measured) - 1];
    }

    public function first(): ?ConsumptionCell
    {
        return $this->measured()[0] ?? null;
    }

    /**
     * Das Mittel über die gemessenen Perioden.
     */
    public function average(): ?Quantity
    {
        $totals = [];

        foreach ($this->measured() as $cell) {
            \assert($cell->total instanceof Quantity);
            $totals[] = $cell->total;
        }

        return Quantity::average($totals);
    }

    /**
     * Die Veränderung vom ersten zum letzten gemessenen Wert.
     */
    public function overall(): Change
    {
        $measured = $this->measured();

        return \count($measured) < 2
            ? new Change(null, null)
            : $measured[\count($measured) - 1]->changeFrom($measured[0]);
    }

    /**
     * Die Veränderung der jüngsten gegenüber der davorliegenden gemessenen Periode.
     */
    public function recent(): Change
    {
        $measured = $this->measured();

        return \count($measured) < 2
            ? new Change(null, null)
            : $measured[\count($measured) - 1]->changeFrom($measured[\count($measured) - 2]);
    }

    public function trend(): ConsumptionTrend
    {
        $percent = $this->overall()->percent();

        return match (true) {
            null === $percent => ConsumptionTrend::Unknown,
            $percent > self::STEADY => ConsumptionTrend::Rising,
            $percent < -self::STEADY => ConsumptionTrend::Falling,
            default => ConsumptionTrend::Steady,
        };
    }

    /**
     * Ob in diese Zeile ein Schätzwert eingegangen ist.
     */
    public function hasEstimate(): bool
    {
        foreach ($this->cells as $cell) {
            if ($cell->estimated) {
                return true;
            }
        }

        return false;
    }

    /**
     * Die Zelle einer bestimmten Periode — für die Sortierung nach einer Spalte.
     */
    public function cellOf(int $periodId): ?ConsumptionCell
    {
        foreach ($this->cells as $cell) {
            if ($cell->period->getId() === $periodId) {
                return $cell;
            }
        }

        return null;
    }
}
