<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Enum\AutomationTriggerKind;

/**
 * Ein Fensterkontakt meldet ein geschlossenes Fenster.
 */
final readonly class WindowClosedTrigger extends WindowTrigger
{
    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::WindowClosed;
    }

    protected function open(): bool
    {
        return false;
    }
}
