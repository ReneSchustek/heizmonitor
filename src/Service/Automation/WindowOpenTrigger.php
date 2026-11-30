<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Enum\AutomationTriggerKind;

/**
 * Ein Fensterkontakt meldet ein offenes Fenster.
 */
final readonly class WindowOpenTrigger extends WindowTrigger
{
    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::WindowOpen;
    }

    protected function open(): bool
    {
        return true;
    }
}
