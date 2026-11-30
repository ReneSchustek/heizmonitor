<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Enum\AutomationTriggerKind;

/**
 * Ein Raum ist wärmer als der eingestellte Wert.
 */
final readonly class TemperatureAboveTrigger extends TemperatureTrigger
{
    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::TemperatureAbove;
    }

    protected function above(): bool
    {
        return true;
    }
}
