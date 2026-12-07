<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Was in einem Zeitraum an Abschlägen fällig war.
 *
 * Die Lücken stehen dabei. Ein Monat ohne erfassten Satz zählt nicht mit und wird
 * genannt; ihn mit dem Vormonat zu füllen wäre eine erfundene Zahlung, und die Summe sähe
 * vollständig aus, ohne es zu sein.
 */
final readonly class PaymentSum
{
    /**
     * @param list<\DateTimeImmutable> $missing die Monatsersten ohne gültigen Satz
     */
    public function __construct(
        public Money $total,
        public Money $water,
        public Money $heating,
        public int $months,
        public array $missing = [],
    ) {
    }

    /**
     * Die Form, in der eine abgeschlossene Periode die Summe festhält.
     *
     * @return array{total: string, water: string, heating: string, months: int, missing: list<string>}
     */
    public function toSnapshot(): array
    {
        return [
            'total' => $this->total->amount,
            'water' => $this->water->amount,
            'heating' => $this->heating->amount,
            'months' => $this->months,
            'missing' => array_map(static fn (\DateTimeImmutable $month): string => $month->format('Y-m-d'), $this->missing),
        ];
    }

    /**
     * @param array{total: string, water: string, heating: string, months: int, missing: list<string>} $snapshot
     */
    public static function fromSnapshot(array $snapshot, string $currency): self
    {
        return new self(
            Money::of($snapshot['total'], $currency),
            Money::of($snapshot['water'], $currency),
            Money::of($snapshot['heating'], $currency),
            $snapshot['months'],
            array_map(static fn (string $month): \DateTimeImmutable => new \DateTimeImmutable($month, new \DateTimeZone('UTC')), $snapshot['missing']),
        );
    }

    public function isComplete(): bool
    {
        return [] === $this->missing;
    }
}
