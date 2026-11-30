<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Der Datenbestand in Zahlen.
 *
 * Er beantwortet die Fragen, die vor jedem Löschen aufkommen: wie viel, wie alt, wie viel
 * Platz — und ob die Verdichtung noch mitkommt.
 */
final readonly class DataStock
{
    public function __construct(
        public int $measurements,
        public ?\DateTimeImmutable $oldest,
        public ?\DateTimeImmutable $newest,
        public int $bytes,
        public ?\DateTimeImmutable $lastAggregation,
        /** Ob die letzte Verdichtung über einen Tag zurückliegt. */
        public bool $aggregationStale = false,
        /** Wann der nächste Löschlauf ansteht; `null` bei unbegrenzter Aufbewahrung. */
        public ?\DateTimeImmutable $nextPrune = null,
    ) {
    }

    /**
     * Der belegte Platz in Mebibyte, auf eine Nachkommastelle.
     */
    public function megabytes(): float
    {
        return round($this->bytes / 1024 / 1024, 1);
    }

    public function isEmpty(): bool
    {
        return 0 === $this->measurements;
    }
}
