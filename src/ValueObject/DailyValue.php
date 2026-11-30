<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Wert an einem Tag — oder das Fehlen eines Werts an diesem Tag.
 *
 * Der Tag ohne Wert gehört mit in die Reihe. Ließe man ihn weg, rückten die übrigen
 * Tage zusammen, und eine Lücke von einer Woche sähe aus wie ein durchgehender Verlauf.
 * Deshalb steht hier `null` und nicht nichts.
 */
final readonly class DailyValue
{
    public function __construct(
        public \DateTimeImmutable $day,
        public ?float $value,
    ) {
    }

    public function isKnown(): bool
    {
        return null !== $this->value;
    }

    /**
     * Die bekannten Zahlen einer Reihe, in ihrer Reihenfolge.
     *
     * @param list<self> $values
     *
     * @return list<float>
     */
    public static function numbers(array $values): array
    {
        return array_values(array_map(
            static fn (self $entry): float => (float) $entry->value,
            array_filter($values, static fn (self $entry): bool => $entry->isKnown()),
        ));
    }
}
