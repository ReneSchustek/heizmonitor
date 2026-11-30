<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\Automation;
use App\ValueObject\AutomationInput;
use App\ValueObject\TriggerMatch;

/**
 * Sonnenaufgang oder Sonnenuntergang, wahlweise mit Versatz.
 *
 * Gerechnet wird aus den Koordinaten des Objekts. Ohne Ort gibt es keinen
 * Sonnenaufgang; ein geschätzter wäre im Dezember um anderthalb Stunden daneben.
 *
 * Derselbe Takt wie beim Zeitauslöser: Der Zeitpunkt gilt für einige Minuten als
 * erreicht, damit ein Neustart des Arbeiters den Tag nicht ausfallen lässt.
 */
abstract readonly class SunTrigger implements AutomationTrigger
{
    /**
     * Ob dieser Auslöser den Sonnenaufgang meint.
     */
    abstract protected function sunrise(): bool;

    public function evaluate(Automation $automation, AutomationInput $input): TriggerMatch
    {
        $sun = $this->sunrise() ? $input->sunrise : $input->sunset;

        if (!$sun instanceof \DateTimeImmutable) {
            return TriggerMatch::missed('automation.observed.no_location');
        }

        if (!$automation->coversWeekday($input->weekday())) {
            return TriggerMatch::missed('automation.observed.other_weekday');
        }

        $offset = (int) round($automation->getTriggerValue() ?? 0.0);
        $due = $sun->modify(\sprintf('%+d minutes', $offset));
        $values = ['%time%' => $due->format('H:i'), '%offset%' => (string) $offset];
        $minutes = ($input->moment->getTimestamp() - $due->getTimestamp()) / 60;

        return $minutes >= 0 && $minutes < TimeTrigger::WINDOW
            ? TriggerMatch::matched('automation.observed.sun_reached', $values)
            : TriggerMatch::missed('automation.observed.sun_not_reached', $values);
    }
}
