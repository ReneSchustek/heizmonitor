<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\ControlCommandGroup;

/**
 * Was aus einem Steuerwunsch geworden ist.
 *
 * Die Ablehnung ist ein Ergebnis, kein Fehler. „Dieses Gerät kann seine Solltemperatur
 * nicht setzen" ist eine Auskunft an den Benutzer und keine Ausnahme im Programmablauf.
 * Eine geworfene Ausnahme ließe den Aufrufer im Unklaren darüber, ob etwas kaputt ist oder
 * ob er etwas verlangt hat, das nicht geht.
 *
 * Der Grund steht als Übersetzungsschlüssel darin: Wer das Ergebnis anzeigt, entscheidet
 * über die Sprache, nicht wer es erzeugt.
 */
final readonly class ControlResult
{
    /**
     * @param array<string, string|int|float> $parameters Werte für den Meldungstext
     */
    private function __construct(
        public bool $accepted,
        public ?ControlCommandGroup $group = null,
        public ?string $reason = null,
        public array $parameters = [],
    ) {
    }

    public static function planned(ControlCommandGroup $group): self
    {
        return new self(true, $group);
    }

    /**
     * @param array<string, string|int|float> $parameters
     */
    public static function refused(string $reason, array $parameters = []): self
    {
        return new self(false, null, $reason, $parameters);
    }
}
