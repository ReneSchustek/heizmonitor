<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\OverrideDevice;
use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Enum\ControlGroupState;
use App\Enum\ControlOperation;
use App\Repository\TemporaryOverrideRepository;
use App\ValueObject\ConfirmedChange;
use App\ValueObject\ControlPlan;
use App\ValueObject\ControlResult;
use App\ValueObject\ExcludedDevice;
use App\ValueObject\PlannedChange;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Beginnt und beendet Auszeiten — und gibt bei der Wiederherstellung nicht auf.
 *
 * Die Fälligkeit kommt aus der Datenbank. Ein Neustart der Anwendung darf keine geplante
 * Wiederherstellung verlieren; deshalb merkt sich kein Prozess etwas, sondern jeder Lauf
 * fragt neu.
 *
 * Eine nicht beendete Absenkung ist der ernste Fall. Sie heizt die Wohnung wochenlang
 * nicht. Eine gescheiterte Wiederherstellung wird deshalb mit wachsendem Abstand wiederholt
 * und danach als Hinweis gemeldet, der stehen bleibt, bis jemand ihn zur Kenntnis nimmt.
 *
 * Geräte ohne gesicherten Vorzustand werden nicht angefasst. Auf einen geratenen Wert
 * zurückzustellen wäre schlimmer als gar nicht — sie stehen im Hinweis.
 *
 * Dazwischen hält er den Wert. Was eine laufende Auszeit an den Geräten zu halten hat
 * und wie der Urlaub in die Anlage kommt, steht in eigenen Diensten; hier wird nur
 * entschieden, wann sie dran sind.
 */
#[WithMonologChannel('control')]
final readonly class OverrideRunner
{
    /** Der Abstand wächst mit jedem Versuch, bleibt aber unter einer Stunde. */
    private const int BACKOFF_LIMIT_IN_MINUTES = 60;

    /** So lange nach dem Ende wird ein Urlaubszeitraum noch gesucht, um ihn auszutragen. */
    private const string VACATION_LOOKBACK = '-8 days';

    public function __construct(
        private TemporaryOverrideRepository $overrides,
        private SuspendedSchedules $schedules,
        private ControlPlanner $planner,
        private HeatingControlService $control,
        private PreviousState $previous,
        private OverrideHold $hold,
        private OverrideVacation $vacation,
        private SettingService $settings,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Ein Durchlauf über alles, was fällig ist.
     *
     * @return int wie viele Auszeiten begonnen, beendet oder nachgefasst wurden
     */
    public function run(): int
    {
        $now = $this->clock->now();
        $done = 0;

        foreach ($this->overrides->findDueToStart($now) as $override) {
            $done += $this->start($override, $now) ? 1 : 0;
        }

        foreach ($this->overrides->findDueToEnd($now) as $override) {
            $done += $this->finish($override, $now) ? 1 : 0;
        }

        foreach ($this->overrides->findDueToRetry($now) as $override) {
            $done += $this->followUp($override, $now) ? 1 : 0;
        }

        $checkedBefore = $now->sub($this->settings->getDuration('override.hold_interval'));

        foreach ($this->overrides->findDueToHold($now, $checkedBefore) as $override) {
            $this->vacation->review($override);
            $done += $this->hold->hold($override, $now) > 0 ? 1 : 0;
            $this->overrides->save($override);
        }

        foreach ($this->overrides->findVacationsToWithdraw($now->modify(self::VACATION_LOOKBACK)) as $override) {
            $done += $this->vacation->withdraw($override, $now) ? 1 : 0;
            $this->overrides->save($override);
        }

        return $done;
    }

    /**
     * Setzt die Sollwerte einer Auszeit und merkt sich, was vorher stand.
     */
    public function start(TemporaryOverride $override, \DateTimeImmutable $now): bool
    {
        // Ein verpasster Zeitraum wird nicht nachgeholt: Die Absenkung gälte für Tage, die
        // schon vorbei sind, und ein gescheiterter Rückweg ließe die Wohnung kalt.
        if ($override->getEndsAt() <= $now) {
            $override->note('override.notice.missed');
            $override->cancelled();
            $this->overrides->save($override);

            return false;
        }

        $devices = $this->devicesOf($override);
        $plan = $this->preview($override, $devices);
        $changes = $this->confirmed($plan);

        foreach ($devices as $device) {
            if ($this->canBeAffected($plan, $device)) {
                $override->affects(new OverrideDevice($device, $this->currentOf($plan, $device)));
            }
        }

        $result = [] === $changes
            ? ControlResult::refused('control.refused.nothing_to_do')
            : $this->control->apply($changes, ControlOperation::SetTarget, $this->reasonFor($override), $override->getActor());

        if (null === $result->group) {
            // Nichts gesetzt heißt auch: nichts wiederherzustellen. Die Auszeit endet hier
            // und sagt warum — sie stumm laufen zu lassen verspräche eine Wirkung, die
            // niemals eintritt.
            $override->note('override.notice.nothing_applied');
            $override->cancelled();
            $this->overrides->save($override);

            return false;
        }

        $this->schedules->suspend($override, $devices);
        $this->noteExcluded($override, $plan->excluded);
        $override->started($result->group);
        $this->vacation->enter($override, $devices);
        // Die erste Gegenprobe nach dem vollen Abstand: Vorher sind die Befehle des Beginns
        // womöglich noch unterwegs.
        $override->checked($now);
        $this->overrides->save($override);

        return true;
    }

    /**
     * Beendet eine laufende Auszeit und stellt den Vorzustand wieder her.
     */
    public function finish(TemporaryOverride $override, \DateTimeImmutable $now): bool
    {
        $applied = $override->getAppliedBy();

        if (null === $applied) {
            // Es war nie etwas gesetzt: Dann gibt es auch nichts zurückzustellen.
            $override->restored();
            $this->schedules->release($override);
            $this->overrides->save($override);

            return true;
        }

        // Solange die Befehle des Beginns unterwegs sind, ist kein Vorzustand gelesen. Jetzt
        // abzuschließen ließe die Wohnung auf dem abweichenden Wert; der nächste Lauf holt es nach.
        if ($applied->getCommands()->exists(static fn (int $key, ControlCommand $command): bool => !$command->isFinished())) {
            return false;
        }

        $this->rememberPreviousStates($override, $applied);
        $changes = $this->previous->restorable($applied);

        if ([] === $changes) {
            // Kein einziger gesicherter Vorzustand. Ein weiterer Versuch änderte daran
            // nichts — der Hinweis bleibt stehen, damit jemand von Hand nachsieht.
            $override->note('override.notice.nothing_restorable');
            $override->restored();
            $this->schedules->release($override);
            $this->overrides->save($override);

            return true;
        }

        $this->noteUnsecured($override, $applied);
        $result = $this->control->apply($changes, ControlOperation::Restore, $this->restoreReasonFor($override), $override->getActor());

        if (null === $result->group) {
            return $this->retryOrGiveUp($override, $now);
        }

        $result->group->restoresGroup($applied);
        $override->restoreOrdered($result->group, $this->nextCheckAt($override, $now));
        $this->overrides->save($override);

        return true;
    }

    /**
     * Sieht nach, was aus einer beauftragten Wiederherstellung geworden ist.
     *
     * Gescheitert heißt: noch einmal senden. Abwarten allein stellt nichts zurück — die
     * gescheiterten Befehle sind durch, und die Wohnung stünde bis zum letzten Versuch auf
     * dem abweichenden Wert.
     */
    public function followUp(TemporaryOverride $override, \DateTimeImmutable $now): bool
    {
        $group = $override->getRestoredBy();

        if (null !== $group && !$group->getState()->isFinished()) {
            // Noch unterwegs: Die Warteschlange bekommt Zeit, dann wird erneut nachgesehen.
            $override->restoreOrdered($group, $this->nextCheckAt($override, $now));
            $this->overrides->save($override);

            return false;
        }

        if (null !== $group && ControlGroupState::Completed === $group->getState()) {
            $override->restored();
            $this->schedules->release($override);
            $this->overrides->save($override);

            return true;
        }

        if ($override->getAttempts() >= $this->settings->getInt('override.restore_attempts')) {
            return $this->giveUp($override);
        }

        return $this->finish($override, $now);
    }

    /**
     * Beendet eine Auszeit von Hand — sofort statt zum vorgesehenen Zeitpunkt.
     */
    public function stop(TemporaryOverride $override, \DateTimeImmutable $now): bool
    {
        if (!$override->getState()->isDeviating()) {
            $override->cancelled();
            $this->schedules->release($override);
            $this->overrides->save($override);

            return true;
        }

        return $this->finish($override, $now);
    }

    /**
     * Die Vorschau: Was die Auszeit an den gewählten Geräten bewirken würde.
     *
     * @param list<SmartHomeDevice> $devices
     */
    public function preview(TemporaryOverride $override, array $devices): ControlPlan
    {
        return $override->isRelative()
            ? $this->planner->relative($override->getProperty(), $devices, (float) $override->getDelta())
            : $this->planner->absolute($override->getProperty(), $devices, (float) $override->getCelsius());
    }

    /**
     * Die Geräte, die eine Auszeit betrifft — aufgelöst erst jetzt.
     *
     * Was heute im Zimmer hängt, ist gemeint; nicht, was beim Anlegen dort hing.
     *
     * @return list<SmartHomeDevice>
     */
    public function devicesOf(TemporaryOverride $override): array
    {
        return $this->planner->devicesOf(
            array_values($override->getRooms()->toArray()),
            array_values($override->getDevices()->toArray()),
            array_values($override->getGroups()->toArray()),
        );
    }

    /**
     * Ein weiterer Versuch — oder das Ende der Fahnenstange.
     */
    private function retryOrGiveUp(TemporaryOverride $override, \DateTimeImmutable $now): bool
    {
        if ($override->getAttempts() < $this->settings->getInt('override.restore_attempts')) {
            $override->restoreOrdered(null, $this->nextCheckAt($override, $now));
            $this->overrides->save($override);

            return false;
        }

        return $this->giveUp($override);
    }

    private function giveUp(TemporaryOverride $override): bool
    {
        $override->note('override.notice.restore_failed');
        $override->failed();
        // Die Zeitpläne laufen wieder: Sie sind der einzige Weg, auf dem die Wohnung ohne
        // Zutun wieder warm wird, solange niemand den Hinweis gesehen hat.
        $this->schedules->release($override);
        $this->overrides->save($override);

        $this->logger->error('Die Auszeit {override} konnte nicht beendet werden. Die Wohnung steht auf dem abweichenden Wert.', [
            'override' => $override->getName(),
            'property' => $override->getProperty()->getName(),
            'attempts' => $override->getAttempts(),
        ]);

        return true;
    }

    /**
     * Wann das nächste Mal nachgesehen wird: mit jedem Versuch später, aber nie später als
     * eine Stunde. Ein Abstand, der endlos wächst, ist von „nie wieder" nicht zu
     * unterscheiden.
     */
    private function nextCheckAt(TemporaryOverride $override, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $minutes = min(2 ** $override->getAttempts(), self::BACKOFF_LIMIT_IN_MINUTES);

        return $now->modify(\sprintf('+%d minutes', $minutes));
    }

    /**
     * Übernimmt den Vorzustand, wie ihn die Ausführung gelesen hat.
     */
    private function rememberPreviousStates(TemporaryOverride $override, ControlCommandGroup $applied): void
    {
        foreach ($applied->getCommands() as $command) {
            foreach ($override->getAffected() as $affected) {
                if ($affected->getDevice() === $command->getDevice()) {
                    $affected->remember($this->previous->targetOf($command));
                }
            }
        }
    }

    private function canBeAffected(ControlPlan $plan, SmartHomeDevice $device): bool
    {
        foreach ($plan->excluded as $excluded) {
            if ($excluded->device === $device && $excluded->neverTakesAValue()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<ExcludedDevice> $excluded
     */
    private function noteExcluded(TemporaryOverride $override, array $excluded): void
    {
        foreach ($excluded as $device) {
            if (!$device->neverTakesAValue()) {
                $override->note('override.notice.devices_left_out');

                return;
            }
        }
    }

    private function noteUnsecured(TemporaryOverride $override, ControlCommandGroup $applied): void
    {
        if ([] !== $this->previous->unsecured($applied)) {
            $override->note('override.notice.partly_restorable');
        }
    }

    /**
     * Die bestätigten Zielwerte aus einer Vorschau.
     *
     * @return list<ConfirmedChange>
     */
    private function confirmed(ControlPlan $plan): array
    {
        return array_map(
            static fn (PlannedChange $change): ConfirmedChange => new ConfirmedChange($change->device, $change->target->value),
            $plan->changes,
        );
    }

    private function currentOf(ControlPlan $plan, SmartHomeDevice $device): ?float
    {
        foreach ($plan->changes as $change) {
            if ($change->device === $device) {
                return $change->current;
            }
        }

        return null;
    }

    private function reasonFor(TemporaryOverride $override): string
    {
        return \sprintf('%s %s', $override->getKind()->suspendsSchedules() ? 'Urlaub' : 'Auszeit', $override->getName());
    }

    private function restoreReasonFor(TemporaryOverride $override): string
    {
        return \sprintf('Ende der Auszeit %s', $override->getName());
    }
}
