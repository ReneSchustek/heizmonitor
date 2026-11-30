<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\AutomationAction;
use App\Enum\AutomationActionKind;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ControlPlanner;
use App\ValueObject\ActionPlan;
use App\ValueObject\AutomationInput;
use App\ValueObject\ConfirmedChange;
use App\ValueObject\PlannedChange;

/**
 * Verstellt die Solltemperatur eines Raums um einen Betrag.
 *
 * Der Bezugswert wird bei der Ausführung gelesen und nicht beim Anlegen der Automation. „Zwei Grad
 * kälter" bezieht sich auf den Wert, der im Augenblick der Ausführung eingestellt ist —
 * alles andere ergäbe irgendwann eine Absenkung gegenüber einer Temperatur, die niemand
 * mehr kennt.
 *
 * Gerechnet wird von der Steuerungskette und nicht hier. Sie kennt Wertebereich und
 * Schrittweite jedes Geräts und schließt aus, was nicht kann; eine zweite Rechnung an dieser
 * Stelle ergäbe irgendwann einen anderen Wert als die Vorschau der Schnellaktion.
 */
final readonly class ChangeTargetAction implements AutomationActionRunner
{
    public function __construct(
        private SmartHomeDeviceRepository $devices,
        private ControlPlanner $planner,
    ) {
    }

    public function kind(): AutomationActionKind
    {
        return AutomationActionKind::ChangeTarget;
    }

    public function plan(AutomationAction $action, AutomationInput $input): ActionPlan
    {
        $room = $action->getRoom();
        $delta = $action->getValue();

        if (null === $room || null === $delta) {
            return new ActionPlan($this->kind(), 'automation.planned.change_target', [], refusal: 'automation.refused.incomplete');
        }

        $plan = $this->planner->relative($input->property, $this->devices->findForRoom($room), $delta);
        $changes = array_values(array_map(
            static fn (PlannedChange $change): ConfirmedChange => new ConfirmedChange($change->device, $change->target->value),
            array_filter($plan->changes, static fn (PlannedChange $change): bool => $change->changes()),
        ));

        return new ActionPlan(
            $this->kind(),
            'automation.planned.change_target',
            [
                '%room%' => $room->getName(),
                '%delta%' => number_format($delta, 1, ',', '.'),
                '%devices%' => (string) \count($changes),
            ],
            $changes,
        );
    }
}
