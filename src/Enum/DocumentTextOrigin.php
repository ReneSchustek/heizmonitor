<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Woher der Text eines Dokuments stammt.
 *
 * Gelesen ist nicht erkannt. Ein PDF trägt seine Zeichen selbst; sie stehen da, wie der
 * Absender sie gesetzt hat. Ein Foto trägt keine — eine Texterkennung rät sie aus Pixeln
 * und verwechselt dabei 8 und 6, 1 und 7. Beides sieht danach gleich aus, deshalb muss der
 * Unterschied am Wert hängenbleiben, sonst wandert ein Zahlendreher unbemerkt in eine
 * Kostenverteilung.
 */
enum DocumentTextOrigin: string
{
    /** Aus dem Dokument selbst gelesen. */
    case Read = 'read';

    /** Aus einem Bild erkannt — eine Vermutung mit Fundstelle. */
    case Recognised = 'recognised';

    public function label(): string
    {
        return 'billing.document.origin.'.$this->value;
    }

    /**
     * Ob ein Wert dieser Herkunft eigens gekennzeichnet gehört.
     *
     * Gelesen ist der Normalfall und braucht keine Marke; erkannt ist die Ausnahme, und wer
     * sie nicht sieht, hält eine Vermutung für eine Ablesung.
     */
    public function needsMarking(): bool
    {
        return self::Recognised === $this;
    }
}
