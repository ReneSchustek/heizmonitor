<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ob ein Auslöser zutrifft — und was er dabei gesehen hat.
 *
 * Auch das Nichtzutreffen trägt eine Beobachtung. „Bad misst 21,0 °C, Schwelle 23,0 °C"
 * beantwortet die Frage, warum eine Automation schweigt; ein blankes „nein" tut das nicht.
 */
final readonly class TriggerMatch
{
    /**
     * @param array<string, string|float> $values die Zahlen des Beobachtungstexts
     */
    private function __construct(
        public bool $matched,
        public string $key,
        public array $values = [],
    ) {
    }

    /**
     * @param array<string, string|float> $values
     */
    public static function matched(string $key, array $values = []): self
    {
        return new self(true, $key, $values);
    }

    /**
     * @param array<string, string|float> $values
     */
    public static function missed(string $key, array $values = []): self
    {
        return new self(false, $key, $values);
    }
}
