<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\AutomationAction;
use App\Enum\AutomationActionKind;
use App\ValueObject\ActionPlan;
use App\ValueObject\AutomationInput;

/**
 * Schickt eine Nachricht über einen eingerichteten Versandweg.
 *
 * Sie greift nicht in die Wohnung ein. Deshalb geht sie auch während eines laufenden
 * Urlaubs hinaus: Wer verreist ist, will erst recht erfahren, was zu Hause geschieht.
 *
 * Ein abgeschalteter Weg wird übergangen und nicht als Fehler gemeldet. Ihn
 * abzuschalten ist eine Entscheidung, keine Störung.
 */
final readonly class NotifyAction implements AutomationActionRunner
{
    public function kind(): AutomationActionKind
    {
        return AutomationActionKind::Notify;
    }

    public function plan(AutomationAction $action, AutomationInput $input): ActionPlan
    {
        $channel = $action->getChannel();

        if (null === $channel || !$channel->isActive()) {
            return new ActionPlan($this->kind(), 'automation.planned.notify', [], refusal: 'automation.refused.no_channel');
        }

        return new ActionPlan(
            $this->kind(),
            'automation.planned.notify',
            ['%channel%' => $channel->getName()],
            channel: $channel,
        );
    }
}
