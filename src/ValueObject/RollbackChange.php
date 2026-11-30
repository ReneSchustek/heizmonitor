<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\ControlCommand;

/**
 * Ein Befehl, der zurückgenommen werden soll — mit dem, was inzwischen geschah.
 *
 * Der aktuelle Wert wird vor der Rücknahme gelesen. Weicht er von dem ab, was die
 * Aktion damals gesetzt hat, hat inzwischen etwas anderes eingegriffen: ein Zeitplan, eine
 * zweite Aktion, ein Handgriff am Thermostat. Dann überschreibt die Rücknahme eine fremde
 * Entscheidung — und sagt es vorher.
 */
final readonly class RollbackChange
{
    public function __construct(
        public ControlCommand $command,
        /** Der Wert, auf den zurückgestellt wird — der Vorzustand von damals. */
        public float $previous,
        /** Was damals gesetzt wurde. */
        public float $applied,
        /** Was jetzt eingestellt ist. `null` heißt: nicht lesbar. */
        public ?float $current = null,
    ) {
    }

    /**
     * Ob seit der Aktion jemand anderes eingegriffen hat.
     */
    public function drifted(): bool
    {
        // Bis 0,05 Grad gilt der Wert als unverändert, wie beim Nachlesen im `ControlExecutor`.
        return null !== $this->current && abs($this->current - $this->applied) > 0.05;
    }
}
