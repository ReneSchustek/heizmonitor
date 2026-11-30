<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Die Veränderung einer Kennzahl gegenüber dem Vorzeitraum.
 *
 * Ohne Vorher gibt es kein Nachher. Fehlt einer der beiden Werte, gibt es keine
 * Veränderung — und keine Null, die eine behauptete.
 *
 * Ein Prozentsatz braucht eine Bezugsgröße. War der Vorwert null, gibt es keinen
 * Prozentsatz; „plus unendlich" ist keine Auskunft.
 */
final readonly class Change
{
    public function __construct(
        public ?float $before,
        public ?float $now,
    ) {
    }

    public function isKnown(): bool
    {
        return null !== $this->before && null !== $this->now;
    }

    public function absolute(): ?float
    {
        return $this->isKnown() ? (float) $this->now - (float) $this->before : null;
    }

    public function percent(): ?float
    {
        $before = $this->before;

        if (!$this->isKnown() || null === $before || 0.0 === $before) {
            return null;
        }

        return ((float) $this->now - $before) / abs($before) * 100;
    }
}
