<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ControlCommand;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\ControlOperation;
use App\Enum\DeviceState;
use App\Enum\OperatingMode;
use App\Port\Dto\ControlAction;
use App\Port\Dto\DeviceReading;
use App\Port\Dto\VacationChange;
use App\Port\Exception\IntegrationException;
use App\Repository\ControlCommandRepository;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Führt einen Steuerbefehl aus — und glaubt der Anlage nicht aufs Wort.
 *
 * Der Vorzustand wird unmittelbar vorher gelesen, nicht aus dem letzten gespeicherten
 * Messwert übernommen. Zwischen Messung und Befehl können Minuten liegen, in denen ein
 * Zeitplan oder ein Handgriff am Thermostat den Wert verändert hat.
 *
 * Nach dem Setzen wird nachgelesen. Eine Anlage, die einen Befehl annimmt und nicht
 * ausführt, darf nicht als Erfolg gelten — sonst steht in der Anwendung eine Temperatur,
 * die im Zimmer niemand eingestellt hat.
 *
 * Eine Sperre je Gerät. Zwei Befehle an dasselbe Thermostat gleichzeitig ergäben zwei
 * Vorzustände, von denen einer falsch ist. Die Sperre läuft von selbst ab: Ein abgestürzter
 * Prozess darf ein Gerät nicht dauerhaft blockieren.
 *
 * Ein zweimal zugestellter Auftrag führt genau einmal aus. Der Befehl wird nur
 * ausgeführt, solange er noch wartet. Steht er auf „läuft“, ohne dass jemand die Sperre
 * hält, ist ein Lauf abgebrochen; dann gilt er als gescheitert und wird nicht nachgeholt.
 */
#[WithMonologChannel('control')]
final readonly class ControlExecutor
{
    /**
     * So lange hält die Sperre je Gerät, wenn niemand sie freigibt.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int LOCK_SECONDS = 60;

    /**
     * Was beim Vergleich von gesetztem und nachgelesenem Wert noch als gleich gilt.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const float TOLERANCE = 0.05;

    public function __construct(
        private ControlCommandRepository $commands,
        private ProviderRegistry $providers,
        private LockFactory $locks,
        private ControlGroups $groups,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return bool `false`, wenn das Gerät gerade belegt ist und der Auftrag wiederkommen muss
     */
    public function execute(ControlCommand $command): bool
    {
        if ($command->isFinished()) {
            // Zweimal zugestellt: Der Befehl ist schon durch. Ein zweites Setzen wäre ein
            // zweiter Eingriff in die Wohnung.
            return true;
        }

        $device = $command->getDevice();
        $lock = $this->locks->createLock(\sprintf('control-device-%d', (int) $device->getId()), self::LOCK_SECONDS);

        if (!$lock->acquire()) {
            // Ein anderer Auftrag arbeitet gerade an diesem Gerät. Der Befehl bleibt wartend.
            return false;
        }

        try {
            if ($command->isPending()) {
                $this->run($command, $device);
            } else {
                $this->fail($command, 'control.problem.interrupted');
            }
        } finally {
            $lock->release();
            $this->groups->close($command->getGroup());
        }

        return true;
    }

    private function run(ControlCommand $command, SmartHomeDevice $device): void
    {
        if (!$device->isActive() || DeviceState::Missing === $device->getState()) {
            // Zwischen Auftrag und Ausführung abgeschaltet oder verschwunden. Kein
            // Fehlschlag der Anlage — der Befehl wird zurückgezogen.
            $command->begin($this->clock->now(), null);
            $command->cancelled('control.problem.device_gone', $this->clock->now());
            $this->commands->save($command);

            return;
        }

        $before = $this->stateOf($device);

        $command->begin($this->clock->now(), $before);
        $command->getGroup()->start();
        $this->commands->save($command);

        $value = $this->valueFor($command, $before);

        if (null === $value) {
            $this->fail($command, 'control.problem.no_reference');

            return;
        }

        if (!$this->isWithinRange($command, $device, $value)) {
            $this->fail($command, 'control.problem.out_of_range');

            return;
        }

        $this->send($command, $device, $value);
    }

    private function send(ControlCommand $command, SmartHomeDevice $device, float|int|bool|string|VacationChange $value): void
    {
        $provider = $this->providers->for($device->getConnection());

        try {
            $outcome = $provider->execute(new ControlAction(
                $device->getExternalId(),
                $command->getOperation()->requires(),
                $value,
                $command->getGroup()->getReason(),
            ));
        } catch (IntegrationException $exception) {
            // Die Meldung der Anbindung steht im Klartext dabei; der Schlüssel sagt, worum
            // es ging. Zugangsdaten stehen dort keine — dafür sorgt die Anbindung.
            $this->fail($command, $exception->getMessage());

            return;
        }

        if (!$outcome->successful) {
            $this->fail($command, $outcome->message ?? 'control.problem.refused');

            return;
        }

        $this->verify($command, $device, $value);
    }

    /**
     * Liest nach, ob die Anlage getan hat, was sie bestätigt hat.
     */
    private function verify(ControlCommand $command, SmartHomeDevice $device, float|int|bool|string|VacationChange $value): void
    {
        if ($value instanceof VacationChange) {
            // Einen Zeitraum liest die Anbindung selbst nach; ein Erfolg ist schon bestätigt.
            $command->succeeded($this->clock->now());
            $this->commands->save($command);

            $this->logger->info('Steuerbefehl {command} ausgeführt: Urlaubszeitraum für {device} {action}.', [
                'command' => $command->getId(),
                'device' => $device->getName(),
                'action' => $value->withdraw ? 'ausgetragen' : 'eingetragen',
                'reason' => $command->getGroup()->getReason(),
            ]);

            return;
        }

        $after = $this->stateOf($device);
        $reached = $this->reachedValue($command->getOperation(), $after);

        if (null === $reached) {
            // Was sich nicht nachlesen lässt, wird nicht als bestätigt ausgegeben — aber
            // auch nicht als Fehlschlag: Die Anlage hat den Befehl angenommen.
            $this->logger->info('Steuerbefehl {command} ohne Gegenprobe: Die Anlage meldet den Wert nicht zurück.', [
                'command' => $command->getId(),
                'device' => $device->getName(),
            ]);

            $command->succeeded($this->clock->now());
            $this->commands->save($command);

            return;
        }

        if (\is_float($value) && abs($reached - (float) $value) > self::TOLERANCE) {
            $this->fail($command, 'control.problem.not_applied');

            return;
        }

        $command->succeeded($this->clock->now());
        $this->commands->save($command);

        $this->logger->info('Steuerbefehl {command} ausgeführt: {device} auf {value}.', [
            'command' => $command->getId(),
            'device' => $device->getName(),
            'value' => $value,
            'reason' => $command->getGroup()->getReason(),
        ]);
    }

    private function fail(ControlCommand $command, string $problem): void
    {
        $command->failed($problem, $this->clock->now());
        $this->commands->save($command);

        $this->logger->warning('Steuerbefehl {command} gescheitert: {problem}', [
            'command' => $command->getId(),
            'device' => $command->getDevice()->getName(),
            'problem' => $problem,
        ]);
    }

    /**
     * Der Wert, der gesetzt werden soll — bei einer Änderung aus dem eben gelesenen
     * Vorzustand gerechnet.
     *
     * @param array<string, scalar>|null $before
     */
    private function valueFor(ControlCommand $command, ?array $before): float|string|VacationChange|null
    {
        $parameters = $command->getParameters();

        return match ($command->getOperation()) {
            ControlOperation::SetTarget, ControlOperation::SetComfort,
            ControlOperation::SetSaving, ControlOperation::Restore => (float) ($parameters['celsius'] ?? 0.0),
            ControlOperation::ChangeTarget => $this->changedTarget($before, (float) ($parameters['delta'] ?? 0.0)),
            ControlOperation::SetMode => (string) ($parameters['mode'] ?? OperatingMode::Automatic->value),
            ControlOperation::ActivateVacation => VacationChange::enter(...$this->vacationOf($parameters)),
            ControlOperation::DeactivateVacation => VacationChange::withdraw(...$this->vacationOf($parameters)),
        };
    }

    /**
     * Beginn, Ende und Temperatur eines Urlaubs, wie der Dienst sie abgelegt hat.
     *
     * @param array<string, scalar> $parameters
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: float}
     */
    private function vacationOf(array $parameters): array
    {
        return [
            self::momentOf($parameters['from'] ?? ''),
            self::momentOf($parameters['until'] ?? ''),
            (float) ($parameters['celsius'] ?? 0.0),
        ];
    }

    /**
     * Ein Zeitpunkt mit seinem Versatz. Ohne Versatz wäre die Ortszeit der Anlage geraten.
     */
    private static function momentOf(bool|float|int|string $value): \DateTimeImmutable
    {
        $moment = \DateTimeImmutable::createFromFormat(\DATE_ATOM, (string) $value);

        if (false === $moment) {
            throw new \LogicException(\sprintf('Ein Urlaub braucht Zeitpunkte mit Versatz, nicht "%s".', (string) $value));
        }

        return $moment;
    }

    /**
     * @param array<string, scalar>|null $before
     */
    private function changedTarget(?array $before, float $delta): ?float
    {
        $target = $before['target'] ?? null;

        // Ohne gelesenen Bezugswert gibt es keine relative Änderung: „Zwei Grad kälter"
        // bezöge sich sonst auf eine Zahl, die niemand kennt.
        return is_numeric($target) ? (float) $target + $delta : null;
    }

    private function isWithinRange(ControlCommand $command, SmartHomeDevice $device, float|int|bool|string|VacationChange $value): bool
    {
        if (!$command->getOperation()->isTemperature() || !\is_float($value)) {
            return true;
        }

        return $device->getTargetRange()?->accepts($value) ?? false;
    }

    /**
     * Der Zustand des Geräts, wie ihn die Anlage jetzt meldet. `null` heißt: nicht lesbar.
     *
     * @return array<string, scalar>|null
     */
    private function stateOf(SmartHomeDevice $device): ?array
    {
        try {
            $readings = $this->providers->for($device->getConnection())->readAll();
        } catch (IntegrationException) {
            return null;
        }

        foreach ($readings as $reading) {
            if ($reading->externalId === $device->getExternalId()) {
                return $this->stateFrom($reading);
            }
        }

        return null;
    }

    /**
     * @return array<string, scalar>
     */
    private function stateFrom(DeviceReading $reading): array
    {
        $state = [];

        foreach ([Capability::TemperatureTarget->value => 'target', Capability::TemperatureRead->value => 'temperature', Capability::ModeRead->value => 'mode'] as $capability => $name) {
            if (\array_key_exists($capability, $reading->values)) {
                $state[$name] = $reading->values[$capability];
            }
        }

        return $state;
    }

    /**
     * Der nachgelesene Wert, der zur Aktion gehört. `null` heißt: nicht nachlesbar.
     *
     * @param array<string, scalar>|null $after
     */
    private function reachedValue(ControlOperation $operation, ?array $after): ?float
    {
        if (null === $after || !$operation->isTemperature()) {
            return null;
        }

        $target = $after['target'] ?? null;

        return is_numeric($target) ? (float) $target : null;
    }
}
