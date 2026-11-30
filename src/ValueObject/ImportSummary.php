<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\BillingField;

/**
 * Der Stand der Prüfung eines Abrechnungsdokuments.
 *
 * Sie steht vor der Übernahme und nicht danach. Wer übernimmt, soll vorher sehen, wofür
 * er einsteht: wie viele Angaben bestätigt, wie viele korrigiert, wie viele verworfen sind
 * — und welche Pflichtangabe noch fehlt.
 *
 * Offen ist nicht dasselbe wie verworfen. Ein offener Wert ist einer, den noch niemand
 * angesehen hat; ihn stillschweigend als erledigt zu zählen wäre genau die ungeprüfte
 * Übernahme, die hier ausgeschlossen ist.
 */
final readonly class ImportSummary
{
    /**
     * @param list<BillingField> $missing Pflichtangaben, die weder erkannt noch nachgetragen sind
     */
    public function __construct(
        public int $open,
        public int $confirmed,
        public int $corrected,
        public int $discarded,
        public array $missing = [],
    ) {
    }

    public function total(): int
    {
        return $this->open + $this->confirmed + $this->corrected + $this->discarded;
    }

    /**
     * Wie viele Angaben nach der Übernahme gelten.
     */
    public function counting(): int
    {
        return $this->confirmed + $this->corrected;
    }

    /**
     * Ob über jede erkannte Angabe entschieden ist.
     */
    public function isSettled(): bool
    {
        return 0 === $this->open;
    }

    /**
     * Ob das Dokument übernommen werden kann.
     */
    public function isComplete(): bool
    {
        return $this->isSettled() && [] === $this->missing;
    }
}
