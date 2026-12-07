<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\ControlCommandState;
use App\Enum\FindingSeverity;
use App\Service\SettingService;
use App\ValueObject\OperationReading;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Was von der Steuerung offen ist und was in den letzten 24 Stunden fehlschlug.
 *
 * Ein hängender Befehl ist schlimmer als ein fehlgeschlagener. Der fehlgeschlagene wird
 * gemeldet; der hängende sieht aus, als käme er noch — und die Anlage steht derweil auf dem
 * alten Wert.
 *
 * Teilfehler bleiben Teilfehler. Gezählt werden Einzelbefehle und nicht Aktionen: „4
 * erfolgreich, 1 fehlgeschlagen" ist die Auskunft, um die es geht.
 */
final readonly class ControlCheck implements OperationCheck
{
    /** Wie viele Fehlschläge der letzten 24 Stunden hingenommen werden, bevor es auffällt. */
    public const string FAILED = 'operations.control_failed';

    /** Ab wann ein offener Befehl als hängend gilt. Gewählter Richtwert, nicht gemessen. */
    private const string STUCK_AFTER = '-15 minutes';

    /** Der Zeitraum, über den zurückgeschaut wird. */
    private const string WINDOW = '-24 hours';

    public function __construct(
        private Connection $database,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    public function key(): string
    {
        return 'control';
    }

    public function position(): int
    {
        return 60;
    }

    public function inspect(): OperationReading
    {
        $pending = $this->countInState(ControlCommandState::Pending);
        $failed = $this->failedRecently();
        $stuck = $this->stuck();

        return new OperationReading(
            $this->key(),
            $stuck > 0 ? FindingSeverity::Remarkable : $this->severityOf($failed),
            (string) $pending,
            [
                'operations.control.failed' => (string) $failed,
                'operations.control.running' => (string) $this->countInState(ControlCommandState::Running),
            ],
            match (true) {
                $stuck > 0 => 'operations.control.stuck',
                $failed > 0 => 'operations.control.failures',
                default => null,
            },
        );
    }

    private function severityOf(int $failed): FindingSeverity
    {
        return $failed > $this->settings->getInt(self::FAILED)
            ? FindingSeverity::Remarkable
            : FindingSeverity::Normal;
    }

    private function countInState(ControlCommandState $state): int
    {
        return (int) $this->database->fetchOne(
            'SELECT COUNT(*) FROM app_control_command WHERE state = :state',
            ['state' => $state->value],
        );
    }

    private function stuck(): int
    {
        return (int) $this->database->fetchOne(
            'SELECT COUNT(*) FROM app_control_command WHERE state IN (:pending, :running) AND created_at < CAST(:before AS timestamptz)',
            [
                'pending' => ControlCommandState::Pending->value,
                'running' => ControlCommandState::Running->value,
                'before' => $this->clock->now()->modify(self::STUCK_AFTER)->format('Y-m-d H:i:sP'),
            ],
        );
    }

    private function failedRecently(): int
    {
        return (int) $this->database->fetchOne(
            'SELECT COUNT(*) FROM app_control_command WHERE state = :state AND finished_at >= CAST(:since AS timestamptz)',
            [
                'state' => ControlCommandState::Failed->value,
                'since' => $this->clock->now()->modify(self::WINDOW)->format('Y-m-d H:i:sP'),
            ],
        );
    }
}
