<?php

declare(strict_types=1);

namespace App\Integration\Billing;

use App\Enum\BillingField;

/**
 * Ein Suchmuster für eine Angabe einer Abrechnung.
 *
 * Das Muster trägt die Fundgruppe `value`; alles davor ist Beschriftung. Die Beschriftung
 * ändert sich mit dem Jahrgang, der Wert nicht — deshalb steht sie im Muster und der Wert
 * in der Gruppe.
 */
final readonly class FieldPattern
{
    public function __construct(
        public BillingField $field,
        public string $pattern,
        /** Die Einheit, in der die Abrechnung diese Angabe führt. */
        public ?string $unit = null,
    ) {
    }

    /**
     * Der Rohtext dieser Angabe in der Zeile — oder nichts, wenn sie dort nicht steht.
     */
    public function findIn(string $line): ?string
    {
        if (1 !== preg_match($this->pattern, $line, $found)) {
            return null;
        }

        return $found['value'] ?? null;
    }
}
