<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Der Zielwert einer geplanten Änderung — und was auf dem Weg dorthin mit ihr geschah.
 *
 * Begrenzt und gerundet wird nie stillschweigend. Wird aus 28 °C bei „+1 °C" wieder
 * 28 °C, weil das Gerät nicht höher geht, steht das in der Vorschau. Wer es nicht sieht,
 * drückt und wundert sich.
 */
final readonly class PlannedTarget
{
    public function __construct(
        public float $value,
        /** Ob der Wert an eine Grenze des Geräts gestoßen ist. */
        public bool $limited = false,
        /** Ob er auf die Schrittweite des Geräts gelegt wurde. */
        public bool $snapped = false,
    ) {
    }

    /**
     * Ob sich gegenüber dem Ausgangswert überhaupt etwas ändert.
     */
    public function changes(float $current): bool
    {
        // Toleranz gegen Gleitkommarauschen, nicht gegen echte Abweichungen.
        return abs($this->value - $current) > 0.001;
    }
}
