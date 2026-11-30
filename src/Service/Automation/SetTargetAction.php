<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\AutomationAction;
use App\Entity\SmartHomeDevice;
use App\Enum\AutomationActionKind;
use App\Enum\Capability;
use App\Enum\DeviceState;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\ActionPlan;
use App\ValueObject\AutomationInput;
use App\ValueObject\ConfirmedChange;

/**
 * Setzt die Solltemperatur eines Raums auf einen festen Wert.
 *
 * Ein Gerät, das den Wert nicht annehmen kann, wird übergangen und nicht gerundet. Wer
 * 30 Grad an ein Thermostat schickt, das bis 28 geht, hat sich vertan; stillschweigend 28
 * daraus zu machen, verbirgt den Fehler.
 */
final readonly class SetTargetAction implements AutomationActionRunner
{
    public function __construct(
        private SmartHomeDeviceRepository $devices,
    ) {
    }

    public function kind(): AutomationActionKind
    {
        return AutomationActionKind::SetTarget;
    }

    public function plan(AutomationAction $action, AutomationInput $input): ActionPlan
    {
        $room = $action->getRoom();
        $celsius = $action->getValue();

        if (null === $room || null === $celsius) {
            return new ActionPlan($this->kind(), 'automation.planned.set_target', [], refusal: 'automation.refused.incomplete');
        }

        $changes = [];

        foreach ($this->devices->findForRoom($room) as $device) {
            if ($this->accepts($device, $celsius)) {
                $changes[] = new ConfirmedChange($device, $celsius);
            }
        }

        return new ActionPlan(
            $this->kind(),
            'automation.planned.set_target',
            [
                '%room%' => $room->getName(),
                '%celsius%' => number_format($celsius, 1, ',', '.'),
                '%devices%' => (string) \count($changes),
            ],
            $changes,
        );
    }

    /**
     * Ob dieses Gerät den Wert überhaupt annehmen kann.
     */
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
