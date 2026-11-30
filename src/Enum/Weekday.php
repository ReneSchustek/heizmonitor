<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Ein Wochentag als Zahl, wie ihn PHP zählt: 1 für Montag bis 7 für Sonntag.
 *
 * Die Zählweise steht an einer Stelle. Verschiedene Bibliotheken beginnen die Woche am
 * Sonntag oder am Montag; wer sich einmal vertut, schaltet die Heizung am falschen Tag.
 */
enum Weekday: int
{
    case Monday = 1;
    case Tuesday = 2;
    case Wednesday = 3;
    case Thursday = 4;
    case Friday = 5;
    case Saturday = 6;
    case Sunday = 7;

    public function label(): string
    {
        return 'weekday.'.$this->value;
    }

    /**
     * Ob dieser Tag zum Wochenende gehört.
     */
    public function isWeekend(): bool
    {
        return self::Saturday === $this || self::Sunday === $this;
    }

    /**
     * Die Aufzählungsfälle zu einer Liste von Zahlen.
     *
     * Nicht `from`: Den Namen hält die Aufzählung selbst besetzt.
     *
     * @param list<int> $numbers
     *
     * @return list<self>
     */
    public static function of(array $numbers): array
    {
        return array_values(array_filter(array_map(
            static fn (int $number): ?self => self::tryFrom($number),
            $numbers,
        )));
    }

    /**
     * Die Zahlen zu einer Liste von Fällen.
     *
     * @param list<self>|mixed $days
     *
     * @return list<int>
     */
    public static function numbers(mixed $days): array
    {
        if (!\is_array($days)) {
            return [];
        }

        return array_values(array_map(
            static fn (self $day): int => $day->value,
            array_filter($days, static fn (mixed $day): bool => $day instanceof self),
        ));
    }
}
