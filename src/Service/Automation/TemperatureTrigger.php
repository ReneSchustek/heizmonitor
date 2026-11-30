<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\Automation;
use App\ValueObject\AutomationInput;
use App\ValueObject\TriggerMatch;

/**
 * Ein Raum ist wärmer oder kälter als ein Wert.
 *
 * Ein veralteter Messwert löst nichts aus. Dass es vor drei Stunden kalt war, ist kein
 * Grund, jetzt zu heizen; für eine ausgefallene Messreihe gibt es die Auffälligkeiten.
 *
 * Beide Richtungen liegen in einer Klasse: Sie unterscheiden sich in einem Vergleichszeichen,
 * und zwei Klassen dafür wären zwei Stellen, an denen jemand denselben Fehler machen kann.
 */
abstract readonly class TemperatureTrigger implements AutomationTrigger
{
    /**
     * Ob dieser Auslöser die obere Richtung meint.
     */
    abstract protected function above(): bool;

    public function evaluate(Automation $automation, AutomationInput $input): TriggerMatch
    {
        $room = $automation->getTriggerRoom();
        $threshold = $automation->getTriggerValue();

        if (null === $room || null === $threshold) {
            return TriggerMatch::missed('automation.observed.no_room');
        }

        $measured = $input->temperatureOf($room);

        if (null === $measured) {
            return TriggerMatch::missed('automation.observed.no_reading', ['%room%' => $room->getName()]);
        }

        $values = [
            '%room%' => $room->getName(),
            '%measured%' => number_format($measured, 1, ',', '.'),
            '%threshold%' => number_format($threshold, 1, ',', '.'),
        ];

        return ($this->above() ? $measured > $threshold : $measured < $threshold)
            ? TriggerMatch::matched('automation.observed.temperature', $values)
            : TriggerMatch::missed('automation.observed.temperature', $values);
    }
}
