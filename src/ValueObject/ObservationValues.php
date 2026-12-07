<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Die Angaben eines Beobachtungstexts in der Schreibweise einer Sprache.
 *
 * Abgelegt wird die Zahl, nicht ihre Darstellung: Dieselbe Beobachtung liest ein deutsches
 * Konto mit Komma und ein englisches mit Punkt. Texte bleiben, wie sie sind.
 */
final class ObservationValues
{
    /**
     * @param array<string, string|float> $values
     *
     * @return array<string, string>
     */
    public static function localized(array $values, string $locale): array
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 1);

        return array_map(
            static fn (string|float $value): string => \is_string($value) ? $value : (string) $formatter->format($value),
            $values,
        );
    }
}
