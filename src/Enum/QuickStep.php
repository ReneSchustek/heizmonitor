<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Schritte der Schnellaktionsleiste.
 *
 * Vier Schritte, keine freie Eingabe. Ein Feld für den Betrag wäre wieder ein Formular
 * — das soll die Leiste ersparen. Wer einen anderen Wert braucht, geht über die
 * Steuerung; wer ein halbes Grad will, ist hier in zwei Klicks fertig.
 *
 * Ein halbes Grad ist der kleinste Schritt, den ein Thermostat annimmt. Feiner
 * anzubieten hieße, eine Genauigkeit zu versprechen, die das Gerät gleich wieder rundet.
 */
enum QuickStep: string
{
    case DownOne = '-1';
    case DownHalf = '-0.5';
    case UpHalf = '0.5';
    case UpOne = '1';

    public function delta(): float
    {
        return (float) $this->value;
    }

    /**
     * Ob der Schritt nach oben geht — die Leiste ordnet danach.
     */
    public function isUpwards(): bool
    {
        return $this->delta() > 0.0;
    }
}
