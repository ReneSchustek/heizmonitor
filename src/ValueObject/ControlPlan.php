<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;
use App\Enum\OperatingMode;

/**
 * Die Vorschau einer Steueraktion: was geschehen soll und was nicht.
 *
 * Die Vorschau ist Pflicht. Ausgeführt wird erst nach ausdrücklicher Bestätigung —
 * eine Aktion, die mehrere Räume auf einmal verstellt, soll niemand aus Versehen auslösen.
 *
 * Ausgeschlossene Geräte stehen dabei, jedes mit seinem Grund. Ein Ergebnis über vier
 * von fünf Geräten, das den fünften verschweigt, sieht vollständig aus und ist es nicht.
 */
final readonly class ControlPlan
{
    /**
     * @param list<PlannedChange>   $changes
     * @param list<ExcludedDevice>  $excluded
     * @param list<SmartHomeDevice> $switching Geräte, die eine andere Betriebsart bekommen
     */
    public function __construct(
        public array $changes = [],
        public array $excluded = [],
        public array $switching = [],
        public ?OperatingMode $mode = null,
    ) {
    }

    public function isExecutable(): bool
    {
        return $this->count() > 0;
    }

    public function count(): int
    {
        return \count($this->changes) + \count($this->switching);
    }

    /**
     * Ob überhaupt etwas ausgewählt war.
     */
    public function isEmpty(): bool
    {
        return 0 === $this->count() && [] === $this->excluded;
    }
}
