<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\Integration\Billing\ImageTextReader;
use App\ValueObject\OperationReading;

/**
 * Ob die Texterkennung vorliegt, mit der abfotografierte Abrechnungen gelesen werden.
 *
 * Ohne sie nimmt die Anwendung Aufnahmen an und kann sie erst beim Lesen nicht
 * verarbeiten. Die Meldung träfe dann den Falschen: Der Benutzer hat alles richtig
 * gemacht, und der Fehler liegt im Aufbau der Maschine. Er gehört deshalb dorthin, wo der
 * Betreiber ihn sieht, bevor jemand seine Abrechnung hochlädt.
 *
 * Ein Fehlen ist eine Warnung und kein Ausfall. Wer nur PDF-Abrechnungen einliest,
 * braucht die Erkennung nie; alles andere läuft unverändert weiter.
 */
final readonly class TextRecognitionCheck implements OperationCheck
{
    public function __construct(
        private ImageTextReader $reader,
    ) {
    }

    public function key(): string
    {
        return 'text_recognition';
    }

    public function position(): int
    {
        return 96;
    }

    public function inspect(): OperationReading
    {
        if ($this->reader->isAvailable()) {
            return new OperationReading($this->key(), FindingSeverity::Normal, 'operations.text_recognition.present');
        }

        return new OperationReading(
            $this->key(),
            FindingSeverity::Remarkable,
            'operations.text_recognition.missing',
            [],
            'operations.text_recognition.hint',
        );
    }
}
