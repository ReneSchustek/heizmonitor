<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\AutomationAction;
use App\Entity\SmartHomeDevice;
use App\Enum\AutomationActionKind;
use App\Enum\Capability;
use App\Enum\DeviceState;
use App\Service\ControlPlanner;
use App\ValueObject\ActionPlan;
use App\ValueObject\AutomationInput;
use App\ValueObject\ConfirmedChange;

/**
 * Stellt eine Gerätegruppe auf einen festen Wert.
 *
 * Ein Gerät wird genau einmal angesprochen, auch wenn es über Raum und Gruppe zweimal
 * ausgewählt wurde — dafür sorgt die Auswahl der Steuerungskette.
 */
final readonly class SwitchGroupAction implements AutomationActionRunner
{
    public function __construct(
        private ControlPlanner $planner,
    ) {
    }

    public function kind(): AutomationActionKind
    {
        return AutomationActionKind::SwitchGroup;
    }

    public function plan(AutomationAction $action, AutomationInput $input): ActionPlan
    {
        $group = $action->getGroup();
        $celsius = $action->getValue();

        if (null === $group || null === $celsius) {
            return new ActionPlan($this->kind(), 'automation.planned.switch_group', [], refusal: 'automation.refused.incomplete');
        }

        $changes = [];

        foreach ($this->planner->devicesOf([], [], [$group]) as $device) {
            if ($this->accepts($device, $celsius)) {
                $changes[] = new ConfirmedChange($device, $celsius);
            }
        }

        return new ActionPlan(
            $this->kind(),
            'automation.planned.switch_group',
            [
                '%group%' => $group->getName(),
                '%celsius%' => number_format($celsius, 1, ',', '.'),
                '%devices%' => (string) \count($changes),
            ],
            $changes,
        );
    }

    private function accepts(SmartHomeDevice $device, float $celsius): bool
    {
        $range = $device->getTargetRange();

        return $device->isActive()
            && DeviceState::Missing !== $device->getState()
            && $device->can(Capability::TemperatureWrite)
            && null !== $range
            && $range->accepts($celsius);
    }
}
