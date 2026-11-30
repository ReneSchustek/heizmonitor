<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Enum\AutomationTriggerKind;

/**
 * Sonnenaufgang, wahlweise mit Versatz in Minuten.
 */
final readonly class SunriseTrigger extends SunTrigger
{
    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::Sunrise;
    }

    protected function sunrise(): bool
    {
        return true;
    }
}
