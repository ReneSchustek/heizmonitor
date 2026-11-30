<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\BillingFieldKind;

/**
 * Deutsche Schreibweisen einer Abrechnung in eine maschinenlesbare Form bringen.
 *
 * `1.100,75` ist ein Betrag, `01.12.2025` ein Datum, und beide tragen den Punkt in
 * verschiedener Bedeutung. Wer das an jeder Fundstelle einzeln behandelt, behandelt es
 * irgendwo falsch — und ein um den Faktor tausend verschobener Betrag fällt in einer
 * Abrechnung erst spät auf.
 *
 * Was sich nicht deuten lässt, wird nicht gedeutet. Die Umwandlung liefert dann
 * nichts, und der Auswerter erzeugt für diese Stelle keinen Wert. Ein halb verstandener
 * Wert wäre schlimmer als gar keiner.
 */
final readonly class GermanNotation
{
    /**
     * Der Rohtext als Wert, der sich weiterverarbeiten lässt — oder nichts.
     */
    public function interpret(string $raw, BillingFieldKind $kind): ?string
    {
        $trimmed = trim($raw);

        if ('' === $trimmed) {
            return null;
        }

        return match ($kind) {
            BillingFieldKind::Money, BillingFieldKind::Number => $this->decimal($trimmed),
            BillingFieldKind::Date => $this->date($trimmed),
            BillingFieldKind::Text => $trimmed,
        };
    }

    /**
     * `1.100,75` wird zu `1100.75`.
     *
     * Der Punkt ist im Deutschen der Tausenderpunkt, das Komma der Dezimaltrenner. Eine Zahl
     * ohne Komma darf keinen Punkt enthalten: `42.300` ist ohne weiteren Hinweis zweideutig,
     * und zweideutig heißt hier nicht gedeutet.
     */
    private function decimal(string $raw): ?string
    {
        $compact = str_replace(' ', '', $raw);

        if (1 === preg_match('/^-?\d+(?:\.\d{3})*,\d+$/', $compact)) {
            return str_replace(',', '.', str_replace('.', '', $compact));
        }

        if (1 === preg_match('/^-?\d+,\d+$/', $compact)) {
            return str_replace(',', '.', $compact);
        }

        if (1 === preg_match('/^-?\d+$/', $compact)) {
            return $compact;
        }

        return null;
    }

    /**
     * `01.12.2025` wird zu `2025-12-01`.
     */
    private function date(string $raw): ?string
    {
        if (1 !== preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $raw, $parts)) {
            return null;
        }

        $day = (int) $parts[1];
        $month = (int) $parts[2];
        $year = (int) $parts[3];

        if (!checkdate($month, $day, $year)) {
            return null;
        }

        return \sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
