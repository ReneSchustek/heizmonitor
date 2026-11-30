<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Enum\AutomationTriggerKind;

/**
 * Sonnenuntergang, wahlweise mit Versatz in Minuten.
 */
final readonly class SunsetTrigger extends SunTrigger
{
    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::Sunset;
    }

    protected function sunrise(): bool
    {
        return false;
    }
}
