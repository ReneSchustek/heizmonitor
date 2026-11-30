<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\SmartHomeDevice;
use App\Entity\User;
use App\Enum\ControlOperation;
use App\Repository\ControlCommandGroupRepository;
use App\ValueObject\ConfirmedChange;
use App\ValueObject\ControlResult;
use App\ValueObject\Duration;
use App\ValueObject\ExcludedDevice;
use App\ValueObject\RollbackChange;
use App\ValueObject\RollbackPlan;
use Symfony\Component\Clock\ClockInterface;

/**
 * Nimmt eine Steueraktion zurück — aber nur, wenn das ehrlich möglich ist.
 *
 * Nur mit gesichertem Vorzustand. Ein Befehl, dessen Zustand vor der Ausführung nicht
 * lesbar war, bleibt außen vor. Eine Rücknahme, die manchmal einen geratenen Wert setzt,
 * ist gefährlicher als keine.
 *
 * Nur innerhalb des Zeitfensters. Nach einem Tag ist der Zustand von damals ohnehin
 * überholt: Ein Zeitplan oder ein Handgriff am Thermostat hat längst eingegriffen.
 *
 * Sie überschreibt nichts. Es entsteht eine neue Aktion, die auf die ursprüngliche
 * verweist; die bleibt unverändert stehen. Anders ließe sich später nicht mehr sagen, was
 * damals wirklich geschah.
 *
 * Eine Rücknahme lässt sich nicht zurücknehmen. Wer den Ausgangszustand wiederhaben
 * will, führt die ursprüngliche Aktion erneut aus.
 */
final readonly class ControlRollback
{
    public function __construct(
        private ControlCommandGroupRepository $groups,
        private HeatingControlService $control,
        private PreviousState $previous,
        private CurrentTargets $targets,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Ob sich diese Aktion überhaupt zurücknehmen lässt.
     */
    public function isAvailable(ControlCommandGroup $group): bool
    {
        if (!$group->getState()->isFinished() || $group->isRollback()) {
            return false;
        }

        return $this->withinWindow($group) && [] !== $this->reversible($group);
    }

    /**
     * Die Vorschau: was zurückgestellt würde, was inzwischen geschah, was außen vor bleibt.
     */
    public function plan(ControlCommandGroup $group): RollbackPlan
    {
        $current = $this->targets->of($this->devicesOf($group));
        $changes = [];
        $excluded = [];

        foreach ($group->getCommands() as $command) {
            $previous = $this->previous->targetOf($command);

            if (null === $previous) {
                $excluded[] = new ExcludedDevice($command->getDevice(), $this->previous->reasonFor($command));

                continue;
            }

            $changes[] = new RollbackChange(
                $command,
                $previous,
                (float) ($command->getParameters()['celsius'] ?? $previous),
                $current[(int) $command->getDevice()->getId()] ?? null,
            );
        }

        return new RollbackPlan($group, $changes, $excluded);
    }

    /**
     * Führt eine bestätigte Rücknahme aus — über denselben Dienst wie jede andere Aktion.
     *
     * Es entsteht eine neue Aktion mit einem Befehl je Gerät; sie verweist auf die
     * ursprüngliche. Die bleibt unverändert stehen.
     */
    public function apply(RollbackPlan $plan, string $reason, ?User $actor = null): ControlResult
    {
        if (!$plan->isExecutable() || !$this->isAvailable($plan->group)) {
            return ControlResult::refused('control.refused.not_reversible');
        }

        $changes = array_map(
            static fn (RollbackChange $change): ConfirmedChange => new ConfirmedChange($change->command->getDevice(), $change->previous),
            $plan->changes,
        );

        $result = $this->control->apply($changes, ControlOperation::Restore, $reason, $actor);

        if ($result->accepted && null !== $result->group) {
            $result->group->restoresGroup($plan->group);
            $this->groups->save($result->group);
        }

        return $result;
    }

    /**
     * Die Geräte, die diese Aktion angefasst hat.
     *
     * @return list<SmartHomeDevice>
     */
    private function devicesOf(ControlCommandGroup $group): array
    {
        return array_map(
            static fn (ControlCommand $command): SmartHomeDevice => $command->getDevice(),
            array_values($group->getCommands()->toArray()),
        );
    }

    /**
     * Die Befehle, die sich zurücknehmen lassen.
     *
     * @return list<ControlCommand>
     */
    private function reversible(ControlCommandGroup $group): array
    {
        $reversible = [];

        foreach ($group->getCommands() as $command) {
            if (null !== $this->previous->targetOf($command)) {
                $reversible[] = $command;
            }
        }

        return $reversible;
    }

    private function withinWindow(ControlCommandGroup $group): bool
    {
        $finished = $group->getFinishedAt() ?? $group->getCreatedAt();
        $window = Duration::seconds($this->settings->getDuration('control.rollback_window'));

        return $finished->getTimestamp() + $window >= $this->clock->now()->getTimestamp();
    }
}
