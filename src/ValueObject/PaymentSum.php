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

    public function isComplete(): bool
    {
        return [] === $this->missing;
    }
}
