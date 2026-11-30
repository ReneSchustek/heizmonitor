<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\ConsumptionColumn;

/**
 * Wonach die Vergleichstabelle geordnet ist.
 *
 * Zwei Arten von Spalte, eine Angabe in der Adresszeile. Die festen Spalten heißen wie
 * ihr Enum-Fall, eine Periodenspalte heißt `periode-<Kennung>`. Beides in einem Parameter zu
 * führen ist keine Sparsamkeit, sondern die Voraussetzung dafür, dass sich eine sortierte
 * Ansicht weitergeben lässt — mit zwei Parametern gäbe es Zustände, die sich widersprechen.
 *
 * Was sich nicht lesen lässt, wird zur Vorgabe. Eine geratene Kennung in der Adresszeile
 * ergibt eine Reihenfolge und keine Fehlerseite.
 */
final readonly class ConsumptionSort
{
    private const string PERIOD_PREFIX = 'periode-';

    private function __construct(
        public ?ConsumptionColumn $column,
        public ?int $periodId,
    ) {
    }

    public static function fromQuery(?string $value): self
    {
        if (null !== $value && str_starts_with($value, self::PERIOD_PREFIX)) {
            $id = substr($value, \strlen(self::PERIOD_PREFIX));

            return 1 === preg_match('/^\d+$/', $id) ? self::byPeriod((int) $id) : self::byColumn(ConsumptionColumn::DEFAULT);
        }

        return self::byColumn(ConsumptionColumn::tryFrom((string) $value) ?? ConsumptionColumn::DEFAULT);
    }

    public static function byColumn(ConsumptionColumn $column): self
    {
        return new self($column, null);
    }

    public static function byPeriod(int $periodId): self
    {
        return new self(null, $periodId);
    }

    /**
     * Wie diese Ordnung in der Adresszeile steht.
     */
    public function value(): string
    {
        return $this->column instanceof ConsumptionColumn
            ? $this->column->value
            : self::PERIOD_PREFIX.$this->periodId;
    }

    public function isColumn(ConsumptionColumn $column): bool
    {
        return $this->column === $column;
    }

    public function isPeriod(int $periodId): bool
    {
        return $this->periodId === $periodId;
    }

    /**
     * Die Richtung für die Sprachausgabe. Eine Periodenspalte ordnet nach Menge und damit
     * absteigend — oben steht, wer am meisten verbraucht hat.
     */
    public function direction(): string
    {
        return $this->column?->direction() ?? 'descending';
    }

    /**
     * Die Ordnung zweier Zeilen. Zeilen ohne Wert stehen hinten.
     */
    public function compare(ConsumptionRow $left, ConsumptionRow $right): int
    {
        $column = $this->column;

        if (null !== $column) {
            return $column->compare($left, $right);
        }

        $periodId = (int) $this->periodId;
        $leftValue = $left->cellOf($periodId)?->total?->asNumber();
        $rightValue = $right->cellOf($periodId)?->total?->asNumber();

        if (null === $leftValue || null === $rightValue) {
            return (null === $leftValue ? 1 : 0) <=> (null === $rightValue ? 1 : 0);
        }

        return $rightValue <=> $leftValue;
    }
}
