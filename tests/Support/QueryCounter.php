<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Zählt, wie viele Anweisungen an die Datenbank gingen.
 *
 * Damit lässt sich eine Zusage prüfen statt behaupten. „Die Seite stellt nicht mehr
 * Abfragen, wenn ein Raum dazukommt" ist eine Aussage über eine Zahl — und ohne diese Zahl
 * fällt eine Abfrage je Raum erst in einem Haus mit zwanzig Räumen auf.
 */
final class QueryCounter
{
    private int $total = 0;

    public function count(): void
    {
        ++$this->total;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function reset(): void
    {
        $this->total = 0;
    }
}
