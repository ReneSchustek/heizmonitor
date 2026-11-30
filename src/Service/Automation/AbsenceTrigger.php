<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\Automation;
use App\Enum\AutomationTriggerKind;
use App\ValueObject\AutomationInput;
use App\ValueObject\TriggerMatch;

/**
 * Es läuft ein Urlaubszeitraum.
 *
 * Dieser Auslöser ist die Ausnahme von der Urlaubsregel. Sonst weicht eine Automation
 * einem laufenden Urlaub aus; eine, die gerade wegen ihm anläuft, darf das nicht — sie wäre
 * sonst eine, die nie ausführt.
 */
final readonly class AbsenceTrigger implements AutomationTrigger
{
    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::Absence;
    }

    public function evaluate(Automation $automation, AutomationInput $input): TriggerMatch
    {
        return $input->absent
            ? TriggerMatch::matched('automation.observed.absent')
            : TriggerMatch::missed('automation.observed.present');
    }
}
