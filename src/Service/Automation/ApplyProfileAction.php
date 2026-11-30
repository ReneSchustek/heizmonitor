<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\AutomationAction;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\AutomationActionKind;
use App\Enum\Capability;
use App\Enum\DeviceState;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\ActionPlan;
use App\ValueObject\AutomationInput;
use App\ValueObject\ConfirmedChange;

/**
 * Wendet ein Heizprofil an.
 *
 * Ohne Raum gilt es für das ganze Objekt. Ein Profil beschreibt eine Temperatur, keine
 * Auswahl; wo es gelten soll, entscheidet die Aktion.
 */
final readonly class ApplyProfileAction implements AutomationActionRunner
{
    public function __construct(
        private SmartHomeDeviceRepository $devices,
    ) {
    }

    public function kind(): AutomationActionKind
    {
        return AutomationActionKind::ApplyProfile;
    }

    public function plan(AutomationAction $action, AutomationInput $input): ActionPlan
    {
        $profile = $action->getProfile();

        if (null === $profile) {
            return new ActionPlan($this->kind(), 'automation.planned.apply_profile', [], refusal: 'automation.refused.incomplete');
        }

        $celsius = $profile->getCelsius();
        $changes = [];

        foreach ($this->chosen($action->getRoom(), $input) as $device) {
            if ($this->accepts($device, $celsius)) {
                $changes[] = new ConfirmedChange($device, $celsius);
            }
        }

        return new ActionPlan(
            $this->kind(),
            'automation.planned.apply_profile',
            [
                '%profile%' => $profile->getName(),
                '%celsius%' => number_format($celsius, 1, ',', '.'),
                '%devices%' => (string) \count($changes),
            ],
            $changes,
        );
    }

    /**
     * Die Geräte eines Raums — oder die des ganzen Objekts.
     *
     * @return list<SmartHomeDevice>
     */
    private function chosen(?Room $room, AutomationInput $input): array
    {
        return $room instanceof Room
            ? $this->devices->findForRoom($room)
            : $this->devices->findForProperty($input->property);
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
