<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\ValueObject\ConfirmedChange;
use App\ValueObject\ExcludedDevice;

/**
 * Was vor einer Steueraktion am Gerät stand — und ob das gesichert ist.
 *
 * Zwei Stellen brauchen dieselbe Antwort: die Rücknahme von Hand und das Ende einer
 * Auszeit. Zwei Fassungen derselben Regel liefen auseinander, und die eine setzte
 * irgendwann einen Wert, den die andere abgelehnt hätte.
 *
 * Wo nichts gesichert ist, wird nicht geraten. Ein Befehl, dessen Zustand vor der
 * Ausführung nicht lesbar war, bleibt außen vor und steht mit Grund dabei.
 */
final readonly class PreviousState
{
    /**
     * Der Vorzustand eines Befehls als Temperatur. `null` heißt: nicht wiederherstellbar.
     */
    public function targetOf(ControlCommand $command): ?float
    {
        if (!$command->isReversible()) {
            return null;
        }

        $target = ($command->getPreviousState() ?? [])['target'] ?? null;

        return is_numeric($target) ? (float) $target : null;
    }

    /**
     * Die Änderungen, mit denen sich der Zustand vor dieser Aktion wiederherstellen lässt.
     *
     * @return list<ConfirmedChange>
     */
    public function restorable(ControlCommandGroup $group): array
    {
        $changes = [];

        foreach ($group->getCommands() as $command) {
            $previous = $this->targetOf($command);

            if (null !== $previous) {
                $changes[] = new ConfirmedChange($command->getDevice(), $previous);
            }
        }

        return $changes;
    }

    /**
     * Die Geräte, die außen vor bleiben — jedes mit seinem Grund.
     *
     * @return list<ExcludedDevice>
     */
    public function unsecured(ControlCommandGroup $group): array
    {
        $excluded = [];

        foreach ($group->getCommands() as $command) {
            if (null === $this->targetOf($command)) {
                $excluded[] = new ExcludedDevice($command->getDevice(), $this->reasonFor($command));
            }
        }

        return $excluded;
    }

    /**
     * Warum ein Befehl nicht wiederherstellbar ist.
     */
    public function reasonFor(ControlCommand $command): string
    {
        return null === $command->getPreviousState()
            ? 'control.rollback.no_previous_state'
            : 'control.rollback.not_successful';
    }
}
