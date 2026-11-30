<?php

declare(strict_types=1);

namespace App\Service\Export;

/**
 * Ein ausgegebener Wert in deutscher Schreibweise.
 *
 * Der Dezimalpunkt kommt aus der Datenbank, nicht aus der Sprache. Roh ausgegeben
 * zerlegte eine deutsche Tabellenkalkulation jede Dezimalzahl in zwei Spalten, und auf einem
 * Ausdruck stünde eine englische Zahl in einem deutschen Satz.
 *
 * Eine Kennung wird nicht zur Kommazahl. Geprüft wird auf einen Punkt: Was keinen hat,
 * bleibt, wie es ist.
 */
final readonly class GermanValue
{
    public function of(mixed $value): string
    {
        if (\is_float($value) || (\is_string($value) && is_numeric($value) && str_contains($value, '.'))) {
            return str_replace('.', ',', (string) $value);
        }

        return null === $value ? '' : (string) $value;
    }
}
