<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Automation;
use App\Entity\AutomationAction;
use App\Enum\AutomationActionKind;

/**
 * Prüft, ob eine Automation überhaupt etwas werden kann.
 *
 * Eine Automation, die nie auslösen kann, entsteht gar nicht erst. Ein Fensterauslöser
 * ohne Fensterkontakt, ein Temperaturauslöser ohne Raum, ein Sonnenauslöser ohne Ort — jedes
 * davon ergäbe eine Regel, die stumm bleibt, und der Betreiber suchte den Fehler an der
 * falschen Stelle.
 *
 * Der Grund ist ein Übersetzungsschlüssel. Wer ihn anzeigt, entscheidet über die
 * Sprache, nicht wer ihn erzeugt.
 */
final readonly class AutomationCheck
{
    /**
     * Der Grund, aus dem diese Automation nicht taugt — oder `null`.
     */
    public function refusalFor(Automation $automation): ?string
    {
        return $this->triggerRefusal($automation) ?? $this->actionRefusal($automation);
    }

    private function triggerRefusal(Automation $automation): ?string
    {
        $trigger = $automation->getTrigger();

        if ($trigger->needsRoom() && null === $automation->getTriggerRoom()) {
            return 'automation.refused.trigger_room';
        }

        if ($trigger->needsDevice() && null === $automation->getTriggerDevice()) {
            return 'automation.refused.trigger_device';
        }

        $required = $trigger->requires();

        if (null !== $required && true !== $automation->getTriggerDevice()?->can($required)) {
            // Ein Fensterauslöser braucht ein Gerät, das ein Fenster meldet.
            return 'automation.refused.trigger_capability';
        }

        if ($trigger->needsLocation() && !$automation->getProperty()->hasLocation()) {
            return 'automation.refused.trigger_location';
        }

        return $this->valueRefusal($automation);
    }

    /**
     * Die Zahl, die der Auslöser braucht — Uhrzeit oder Wert.
     */
    private function valueRefusal(Automation $automation): ?string
    {
        $trigger = $automation->getTrigger();

        if ($trigger->needsTime() && (null === $automation->getTriggerHour() || null === $automation->getTriggerMinute())) {
            return 'automation.refused.trigger_time';
        }

        return $trigger->needsValue() && null === $automation->getTriggerValue()
            ? 'automation.refused.trigger_value'
            : null;
    }

    private function actionRefusal(Automation $automation): ?string
    {
        if ([] === $automation->orderedActions()) {
            return 'automation.refused.no_action';
        }

        foreach ($automation->orderedActions() as $action) {
            $refusal = $this->incomplete($action);

            if (null !== $refusal) {
                return $refusal;
            }
        }

        return null;
    }

    private function incomplete(AutomationAction $action): ?string
    {
        $kind = $action->getKind();

        return match (true) {
            $kind->needsValue() && null === $action->getValue() => 'automation.refused.action_value',
            $kind->needsProfile() && null === $action->getProfile() => 'automation.refused.action_profile',
            $kind->needsGroup() && null === $action->getGroup() => 'automation.refused.action_group',
            AutomationActionKind::Notify === $kind && null === $action->getChannel() => 'automation.refused.action_channel',
            $kind->needsRoom() && null === $action->getRoom() => 'automation.refused.action_room',
            default => null,
        };
    }
}
