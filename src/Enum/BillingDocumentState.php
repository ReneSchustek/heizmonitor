<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie weit ein Abrechnungsdokument gekommen ist.
 *
 * Die Reihenfolge ist der Sinn dieser Aufzählung. Zwischen dem Einlesen und der
 * Übernahme steht ein Halt, an dem ein Mensch für jeden Wert einsteht. Ohne eigenen
 * Zustand dafür wäre nicht zu sagen, ob eine Zahl schon wirkt oder nur erkannt wurde.
 */
enum BillingDocumentState: string
{
    /** Archiviert, aber noch nicht ausgewertet. */
    case Uploaded = 'uploaded';

    /** Ausgewertet — die erkannten Werte warten auf die Prüfung. */
    case Parsed = 'parsed';

    /** Geprüft und übernommen. Ab hier hängen Kosten und Zahlungen daran. */
    case Confirmed = 'confirmed';

    /** Verworfen. Das Original bleibt archiviert und ist erneut auswertbar. */
    case Rejected = 'rejected';

    public function label(): string
    {
        return 'billing.document.state.'.$this->value;
    }

    /**
     * Ob die Werte dieses Dokuments wirksam sind.
     */
    public function isAdopted(): bool
    {
        return self::Confirmed === $this;
    }
}
