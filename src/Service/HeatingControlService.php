<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\SmartHomeDevice;
use App\Entity\User;
use App\Enum\ControlOperation;
use App\Enum\DeviceState;
use App\Enum\OperatingMode;
use App\Message\ExecuteControlCommand;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\ControlCommandRepository;
use App\ValueObject\ConfirmedChange;
use App\ValueObject\ControlResult;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Der einzige Weg, an dem die Anwendung etwas in der Wohnung verstellt.
 *
 * Kein Steuerbefehl aus einem Controller heraus. Ein Controller ruft diesen Dienst; er
 * kennt weder Anlage noch Warteschlange. Sonst gäbe es am Ende drei Wege, eine Temperatur
 * zu setzen, und nur einer davon führte ins Protokoll.
 *
 * Jeder Einzelaufruf durchläuft dieselbe Kette: Fähigkeit prüfen, Wertebereich prüfen, Befehl
 * anlegen, Auftrag geben. Ausgeführt wird asynchron — eine Anlage, die nicht antwortet,
 * darf keine Anfrage blockieren.
 *
 * Abgelehnt wird vor dem Anlegen. Ein Befehl an ein abgeschaltetes Gerät, an eines ohne
 * die nötige Fähigkeit oder mit einem Wert außerhalb des Regelbereichs entsteht gar nicht
 * erst — es gäbe sonst eine Zeile in der Datenbank, die nie etwas werden kann.
 *
 * Der Wert wird nicht gerundet. Wer 30 Grad an ein Thermostat schickt, das bis 28 geht,
 * hat sich vertan; stillschweigend 28 daraus zu machen, verbirgt den Fehler.
 */
final readonly class HeatingControlService
{
    public function __construct(
        private ControlCommandGroupRepository $groups,
        private ControlCommandRepository $commands,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Setzt die Solltemperatur auf einen festen Wert.
     */
    public function setTargetTemperature(SmartHomeDevice $device, float $celsius, string $reason, ?User $actor = null): ControlResult
    {
        return $this->plan($device, ControlOperation::SetTarget, ['celsius' => $celsius], $reason, $actor);
    }

    /**
     * Verstellt die Solltemperatur um einen Betrag.
     *
     * Der Bezugswert wird erst bei der Ausführung gelesen. Zwischen Wunsch und
     * Ausführung können Minuten liegen, in denen ein Zeitplan oder ein Handgriff am
     * Thermostat den Wert verändert hat — dann bezöge sich „zwei Grad kälter" auf eine
     * Temperatur, die niemand mehr eingestellt hat.
     */
    public function changeTargetTemperature(SmartHomeDevice $device, float $delta, string $reason, ?User $actor = null): ControlResult
    {
        return $this->plan($device, ControlOperation::ChangeTarget, ['delta' => $delta], $reason, $actor);
    }

    public function setComfortTemperature(SmartHomeDevice $device, float $celsius, string $reason, ?User $actor = null): ControlResult
    {
        return $this->plan($device, ControlOperation::SetComfort, ['celsius' => $celsius], $reason, $actor);
    }

    public function setSavingTemperature(SmartHomeDevice $device, float $celsius, string $reason, ?User $actor = null): ControlResult
    {
        return $this->plan($device, ControlOperation::SetSaving, ['celsius' => $celsius], $reason, $actor);
    }

    public function setMode(SmartHomeDevice $device, OperatingMode $mode, string $reason, ?User $actor = null): ControlResult
    {
        return $this->plan($device, ControlOperation::SetMode, ['mode' => $mode->value], $reason, $actor);
    }

    /**
     * Trägt einen Urlaubszeitraum an allen Geräten ein, die ihn annehmen — in einer Aktion.
     *
     * Beginn und Ende gehen in der Zeitzone hinaus, in der sie übergeben werden. Die
     * Anlage rechnet in Ortszeit; der Aufrufer kennt das Objekt und damit die Zone.
     *
     * Ein Gerät ohne die Fähigkeit oder mit einer Temperatur außerhalb seines Bereichs
     * bleibt außen vor, statt die ganze Aktion zu verhindern.
     *
     * @param list<SmartHomeDevice> $devices
     */
    public function enterVacation(array $devices, \DateTimeImmutable $from, \DateTimeImmutable $until, float $celsius, string $reason, ?User $actor = null): ControlResult
    {
        if ($until <= $from) {
            return ControlResult::refused('control.refused.bad_period');
        }

        $able = array_values(array_filter(
            $devices,
            fn (SmartHomeDevice $device): bool => $device->isActive()
                && DeviceState::Missing !== $device->getState()
                && $device->can(ControlOperation::ActivateVacation->requires())
                && null === $this->refusalForTemperature($device, $celsius),
        ));

        if ([] === $able) {
            return ControlResult::refused('control.refused.nothing_to_do');
        }

        $group = $this->newGroup($able[0], ControlOperation::ActivateVacation, $reason, $actor);
        $parameters = ['from' => $from->format(\DATE_ATOM), 'until' => $until->format(\DATE_ATOM), 'celsius' => $celsius];

        foreach ($able as $device) {
            $this->add($group, $device, ControlOperation::ActivateVacation, $parameters);
        }

        $this->dispatch($group);

        return ControlResult::planned($group);
    }

    /**
     * Trägt wieder aus, was eine Aktion eingetragen hat.
     *
     * Auch dort, wo das Eintragen als gescheitert gilt. Ist nur das Nachlesen
     * gescheitert, steht der Zeitraum trotzdem in der Anlage — und ein Zeitraum ohne Jahr
     * kehrt jedes Jahr wieder. Wo nichts steht, ist das Austragen ohnehin ein Erfolg.
     */
    public function withdrawVacation(ControlCommandGroup $entered, string $reason, ?User $actor = null): ControlResult
    {
        $commands = array_values(array_filter(
            $entered->getCommands()->toArray(),
            static fn (ControlCommand $command): bool => ControlOperation::ActivateVacation === $command->getOperation(),
        ));

        if ([] === $commands) {
            return ControlResult::refused('control.refused.nothing_to_do');
        }

        $group = $this->newGroup($commands[0]->getDevice(), ControlOperation::DeactivateVacation, $reason, $actor);

        foreach ($commands as $command) {
            $this->add($group, $command->getDevice(), ControlOperation::DeactivateVacation, $command->getParameters());
        }

        $this->dispatch($group);

        return ControlResult::planned($group);
    }

    /**
     * Nimmt einen Befehl zurück: Er stellt den Zustand von vorher wieder her.
     *
     * Nur mit gesichertem Vorzustand. Ließ sich der Zustand vor der Ausführung nicht
     * lesen, gibt es nichts, worauf zurückgestellt werden könnte — und auf einen geratenen
     * Wert zurückzustellen wäre schlimmer als gar nicht.
     */
    public function restorePreviousState(ControlCommand $command, string $reason, ?User $actor = null): ControlResult
    {
        if (!$command->isReversible()) {
            return ControlResult::refused('control.refused.not_reversible');
        }

        $previous = $command->getPreviousState();
        $celsius = $previous['target'] ?? null;

        if (!is_numeric($celsius)) {
            return ControlResult::refused('control.refused.not_reversible');
        }

        return $this->plan($command->getDevice(), ControlOperation::Restore, ['celsius' => (float) $celsius], $reason, $actor);
    }

    /**
     * Führt eine bestätigte Vorschau aus: eine Aktion, ein Befehl je Gerät.
     *
     * Der bestätigte Wert wird gesendet, nicht neu gerechnet. Die Vorschau ist
     * verbindlich; würde die Ausführung noch einmal vom aktuellen Wert ausgehen, käme
     * womöglich etwas anderes heraus, als jemand bestätigt hat.
     *
     * Die Aktion trägt trotzdem, was jemand vorhatte — „Solltemperatur verstellen" —, der
     * einzelne Befehl den festen Wert. Beides zusammen erklärt später den Eintrag im
     * Protokoll.
     *
     * @param list<ConfirmedChange> $changes
     */
    public function apply(array $changes, ControlOperation $operation, string $reason, ?User $actor = null): ControlResult
    {
        if ([] === $changes) {
            return ControlResult::refused('control.refused.nothing_to_do');
        }

        $group = $this->newGroup($changes[0]->device, $operation, $reason, $actor);
        $target = ControlOperation::ChangeTarget === $operation ? ControlOperation::SetTarget : $operation;

        foreach ($changes as $change) {
            $this->add($group, $change->device, $target, ['celsius' => $change->celsius]);
        }

        $this->dispatch($group);

        return ControlResult::planned($group);
    }

    /**
     * Setzt die Betriebsart für mehrere Geräte in einer Aktion.
     *
     * @param list<SmartHomeDevice> $devices
     */
    public function applyMode(array $devices, OperatingMode $mode, string $reason, ?User $actor = null): ControlResult
    {
        $able = array_values(array_filter(
            $devices,
            static fn (SmartHomeDevice $device): bool => $device->isActive()
                && DeviceState::Missing !== $device->getState()
                && $device->can(ControlOperation::SetMode->requires()),
        ));

        if ([] === $able) {
            return ControlResult::refused('control.refused.nothing_to_do');
        }

        $group = $this->newGroup($able[0], ControlOperation::SetMode, $reason, $actor);

        foreach ($able as $device) {
            $this->add($group, $device, ControlOperation::SetMode, ['mode' => $mode->value]);
        }

        $this->dispatch($group);

        return ControlResult::planned($group);
    }

    /**
     * Die Kette, die jeder Aufruf durchläuft.
     *
     * @param array<string, scalar> $parameters
     */
    private function plan(SmartHomeDevice $device, ControlOperation $operation, array $parameters, string $reason, ?User $actor): ControlResult
    {
        $refusal = $this->refusalFor($device, $operation, $parameters);

        if (null !== $refusal) {
            return $refusal;
        }

        $group = $this->newGroup($device, $operation, $reason, $actor);
        $this->add($group, $device, $operation, $parameters);

        $this->dispatch($group);

        return ControlResult::planned($group);
    }

    private function newGroup(SmartHomeDevice $device, ControlOperation $operation, string $reason, ?User $actor): ControlCommandGroup
    {
        $group = new ControlCommandGroup(
            $device->getConnection()->getProperty(),
            $operation,
            $reason,
            $this->clock->now(),
            $actor,
        );

        $this->groups->save($group);

        return $group;
    }

    /**
     * Legt einen Befehl an; beauftragt wird erst, wenn die Aktion vollständig ist.
     *
     * @param array<string, scalar> $parameters
     */
    private function add(ControlCommandGroup $group, SmartHomeDevice $device, ControlOperation $operation, array $parameters): void
    {
        $command = new ControlCommand($group, $device, $operation, $parameters, $this->clock->now());
        $group->addCommand($command);
        $this->commands->save($command);
    }

    /**
     * Beauftragt alle Befehle einer Aktion.
     *
     * Erst jetzt: Sonst fände der Arbeiter nach dem ersten Befehl keinen offenen mehr und
     * schlösse die Aktion ab, bevor die übrigen angelegt sind.
     */
    private function dispatch(ControlCommandGroup $group): void
    {
        // Ausgeführt wird asynchron: Eine Anlage, die nicht antwortet, darf die Anfrage
        // nicht aufhalten, in der jemand auf eine Antwort wartet.
        foreach ($group->getCommands() as $command) {
            $this->bus->dispatch(new ExecuteControlCommand((int) $command->getId()));
        }
    }

    /**
     * Warum der Befehl nicht angelegt wird — oder `null`, wenn nichts dagegen spricht.
     *
     * @param array<string, scalar> $parameters
     */
    private function refusalFor(SmartHomeDevice $device, ControlOperation $operation, array $parameters): ?ControlResult
    {
        if (!$device->isActive()) {
            return ControlResult::refused('control.refused.inactive', ['%device%' => $device->getName()]);
        }

        if (DeviceState::Missing === $device->getState()) {
            return ControlResult::refused('control.refused.offline', ['%device%' => $device->getName()]);
        }

        if (!$device->can($operation->requires())) {
            return ControlResult::refused('control.refused.capability', ['%device%' => $device->getName()]);
        }

        return $operation->isTemperature() && \array_key_exists('celsius', $parameters)
            ? $this->refusalForTemperature($device, (float) $parameters['celsius'])
            : null;
    }

    /**
     * Der Wertebereich, so wie das Gerät ihn meldet.
     */
    private function refusalForTemperature(SmartHomeDevice $device, float $celsius): ?ControlResult
    {
        $range = $device->getTargetRange();

        if (null === $range) {
            // Ohne gemeldeten Bereich lässt sich nichts prüfen — und was sich nicht prüfen
            // lässt, wird nicht gesetzt.
            return ControlResult::refused('control.refused.no_range', ['%device%' => $device->getName()]);
        }

        if (!$range->accepts($celsius)) {
            return ControlResult::refused('control.refused.out_of_range', [
                '%value%' => $celsius,
                '%minimum%' => $range->minimum,
                '%maximum%' => $range->maximum,
                '%step%' => $range->step,
            ]);
        }

        return null;
    }
}
