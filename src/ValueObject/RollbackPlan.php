<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\ControlCommandGroup;

/**
 * Die Vorschau einer Rücknahme.
 *
 * Zurückgenommen wird nur, was ehrlich möglich ist. Ein Befehl ohne gesicherten
 * Vorzustand bleibt außen vor — eine Rücknahme, die manchmal einen geratenen Wert setzt,
 * ist gefährlicher als keine.
 */
final readonly class RollbackPlan
{
    /**
     * @param list<RollbackChange> $changes
     * @param list<ExcludedDevice> $excluded
     */
    public function __construct(
        public ControlCommandGroup $group,
        public array $changes = [],
        public array $excluded = [],
    ) {
    }

    public function isExecutable(): bool
    {
        return [] !== $this->changes;
    }

    /**
     * Ob mindestens ein Gerät seit der Aktion von anderer Seite verstellt wurde.
     */
    public function hasDrift(): bool
    {
        foreach ($this->changes as $change) {
            if ($change->drifted()) {
                return true;
            }
        }

        return false;
    }
}
