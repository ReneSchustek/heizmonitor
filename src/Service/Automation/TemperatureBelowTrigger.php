<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Enum\AutomationTriggerKind;

/**
 * Ein Raum ist kälter als der eingestellte Wert.
 */
final readonly class TemperatureBelowTrigger extends TemperatureTrigger
{
    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::TemperatureBelow;
    }

    protected function above(): bool
    {
        return false;
    }
}
