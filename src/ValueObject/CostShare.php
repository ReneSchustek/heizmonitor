<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\CostKind;

/**
 * Was eine Kostenart an der Gesamtsumme ausmacht.
 *
 * Der Anteil steht in Tausendsteln und nicht als Gleitkommazahl. Er wird gezeichnet und
 * angezeigt; eine gerundete Zahl, aus der später weitergerechnet würde, wäre der Anfang
 * einer Summe, die niemand nachrechnen kann.
 */
final readonly class CostShare
{
    public function __construct(
        public string $name,
        public CostKind $kind,
        public Money $amount,
        /** Der Anteil an der Gesamtsumme in Tausendsteln. */
        public int $permille,
    ) {
    }

    /**
     * Die Breite des Balkens in Prozent — die Zahl, die in die Vorlage geht.
     */
    public function percent(): float
    {
        return $this->permille / 10;
    }
}
