<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\Automation;
use App\Enum\AutomationTriggerKind;
use App\ValueObject\AutomationInput;
use App\ValueObject\TriggerMatch;

/**
 * Ein Gerät hat sich länger nicht gemeldet.
 *
 * Ohne je einen Kontakt gibt es keine Zeit ohne Kontakt. Ein neu übernommenes Gerät wäre
 * sonst von der ersten Minute an ein Auslöser.
 */
final readonly class DeviceUnreachableTrigger implements AutomationTrigger
{
    public function kind(): AutomationTriggerKind
    {
        return AutomationTriggerKind::DeviceUnreachable;
    }

    public function evaluate(Automation $automation, AutomationInput $input): TriggerMatch
    {
        $device = $input->deviceOf($automation->getTriggerDevice());
        $threshold = $automation->getTriggerValue();

        if (null === $device || null === $threshold) {
            return TriggerMatch::missed('automation.observed.no_device');
        }

        $contact = $device->getLastContactAt();

        if (!$contact instanceof \DateTimeImmutable) {
            return TriggerMatch::missed('automation.observed.never_seen', ['%device%' => $device->getName()]);
        }

        $minutes = ($input->moment->getTimestamp() - $contact->getTimestamp()) / 60;
        $values = [
            '%device%' => $device->getName(),
            '%minutes%' => (string) (int) round($minutes),
            '%threshold%' => (string) (int) round($threshold),
        ];

        return $minutes >= $threshold
            ? TriggerMatch::matched('automation.observed.unreachable', $values)
            : TriggerMatch::missed('automation.observed.reachable', $values);
    }
}
