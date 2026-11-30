<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\Automation;
use App\Enum\AutomationTriggerKind;
use App\ValueObject\AutomationInput;
use App\ValueObject\TriggerMatch;

/**
 * Ein fester Zeitpunkt an bestimmten Wochentagen.
 *
 * Ein verpasster Lauf ist ein verspäteter Lauf. Der Auslöser trifft in einem Fenster von
 * einigen Minuten zu, nicht auf die Sekunde: Ein Neustart des Arbeiters darf eine Automation
 * nicht einen Tag lang ausfallen lassen. Im Fenster meldet er bei jedem Lauf einen Treffer;
 * dass nur der erste ausführt, hält die Automation selbst fest.
 */
final readonly class TimeTrigger implements AutomationTrigger
{
    /**
     * So viele Minuten nach dem Zeitpunkt gilt er noch als erreicht.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    public const int WINDOW = 5;

    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::Time;
    }

    public function evaluate(Automation $automation, AutomationInput $input): TriggerMatch
    {
        $hour = $automation->getTriggerHour();
        $minute = $automation->getTriggerMinute();
        $values = ['%time%' => \sprintf('%02d:%02d', $hour ?? 0, $minute ?? 0)];

        if (null === $hour || null === $minute) {
            return TriggerMatch::missed('automation.observed.no_time');
        }

        if (!$automation->coversWeekday($input->weekday())) {
            return TriggerMatch::missed('automation.observed.other_weekday', $values);
        }

        $due = $hour * 60 + $minute;
        $now = $input->minuteOfDay();

        return $now >= $due && $now < $due + self::WINDOW
            ? TriggerMatch::matched('automation.observed.time_reached', $values)
            : TriggerMatch::missed('automation.observed.time_not_reached', $values);
    }
}
