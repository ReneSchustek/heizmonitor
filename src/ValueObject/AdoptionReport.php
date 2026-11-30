<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\BillingField;

/**
 * Was bei der Übernahme eines Abrechnungsdokuments tatsächlich entstanden ist.
 *
 * Ein Teilerfolg wird als Teilerfolg gemeldet. „Übernommen" allein verschwiege, dass für
 * eine Angabe keine Kostenart bereitstand und deshalb kein Posten entstanden ist. Wer das
 * erst beim nächsten Blick auf die Periode merkt, sucht den Fehler an der falschen Stelle.
 */
final readonly class AdoptionReport
{
    /**
     * @param list<BillingField> $withoutCategory Beträge, für die keine passende Kostenart angelegt ist
     */
    public function __construct(
        public int $costsCreated,
        public array $withoutCategory = [],
        /** Bestätigte Angaben, aus denen kein Posten entsteht — sie bleiben am Dokument. */
        public int $kept = 0,
        /** Erfassungsgeräte, die es vorher nicht gab. */
        public int $devicesCreated = 0,
        /** Ablesungen, die aus den Geräteblöcken entstanden sind. */
        public int $readingsCreated = 0,
        /**
         * Geräte, für die schon eine Ablesung dieser Periode vorlag.
         *
         * Sie werden nicht überschrieben: Eine zweite Abrechnung über denselben Zeitraum ist
         * ein Fall für die Prüfung, nicht für ein stilles Ersetzen.
         */
        public int $readingsSkipped = 0,
    ) {
    }

    public function isComplete(): bool
    {
        return [] === $this->withoutCategory;
    }
}
