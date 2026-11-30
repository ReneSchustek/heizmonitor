<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was mit einem einzelnen erkannten Wert geschehen ist.
 *
 * Erkannt ist noch keine Zusage. Solange ein Wert hier steht, hat ihn eine Maschine
 * gelesen und niemand bestätigt; er darf nichts auslösen. Erst bestätigt oder korrigiert
 * steht ein Mensch dafür ein.
 *
 * Korrigiert ist nicht dasselbe wie bestätigt. Beide gelten, aber nur bei der
 * Korrektur weicht der gültige Wert vom gelesenen ab — und genau das muss später sichtbar
 * bleiben.
 */
enum BillingValueState: string
{
    case Detected = 'detected';
    case Confirmed = 'confirmed';
    case Corrected = 'corrected';
    case Discarded = 'discarded';

    public function label(): string
    {
        return 'billing.document.value_state.'.$this->value;
    }

    /**
     * Ob dieser Wert bei der Übernahme zählt.
     */
    public function counts(): bool
    {
        return self::Confirmed === $this || self::Corrected === $this;
    }
}
