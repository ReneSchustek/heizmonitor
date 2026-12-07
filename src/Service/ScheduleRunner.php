<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\HeatingSchedule;
use App\Entity\SmartHomeDevice;
use App\Repository\HeatingScheduleRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\Duration;
use App\ValueObject\SwitchPoint;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Führt fällige Umschaltpunkte aus.
 *
 * Jede Umschaltung läuft über den Steuerungsdienst und erscheint in der Historie — als
 * „durch Zeitplan" und nicht als Benutzeraktion. Ein zweiter Weg in die Wohnung, an der
 * Historie vorbei, wäre genau der, den später niemand erklären kann.
 *
 * Eine kurz verpasste Umschaltung wird nachgeholt. Ein Neustart oder eine Wartung darf
 * die Wohnung nicht auf dem Nachtwert stehen lassen. Ein Umschaltpunkt, der älter ist als
 * die Nachholfrist (Einstellung `schedule.catch_up`), wird dagegen verworfen und
 * protokolliert: Er kommt aus einer anderen Tageszeit.
 *
 * Nur der letzte fällige Punkt wird gesetzt. Wer nach einem längeren Ausfall vier
 * Umschaltungen nachholte, verstellte die Wohnung viermal in einer Sekunde — gültig ist
 * der letzte.
 */
#[WithMonologChannel('control')]
final readonly class ScheduleRunner
{
    public function __construct(
        private HeatingScheduleRepository $schedules,
        private SmartHomeDeviceRepository $devices,
        private SchedulePlan $plan,
        private HeatingControlService $control,
        private CurrentTargets $targets,
        private SettingService $settings,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Ein Durchlauf über alle laufenden Pläne.
     *
     * @return int wie viele Umschaltungen ausgelöst wurden
     */
    public function run(): int
    {
        $now = $this->clock->now();
        $switched = 0;

        foreach ($this->schedules->findActive() as $schedule) {
            $switched += $this->runSchedule($schedule, $now);
        }

        return $switched;
    }

    private function runSchedule(HeatingSchedule $schedule, \DateTimeImmutable $now): int
    {
        $since = $schedule->getLastAppliedAt();

        if (null === $since) {
            // Beim ersten Lauf wird nichts nachgeholt: Ein frisch angelegter Plan soll die
            // Wohnung nicht rückwirkend verstellen.
            $schedule->applied($now);
            $this->schedules->save($schedule);

            return 0;
        }

        $due = $this->plan->between($schedule, $since, $now);

        if ([] === $due) {
            return 0;
        }

        // Der zuletzt vom Plan gesetzte Wert, bevor er überschrieben wird: Er ist die
        // Grundlage der Kollisionserkennung. Gegen den neuen Wert verglichen meldete jede
        // Umschaltung auf einen anderen Sollwert eine Kollision, die es nicht gibt.
        $previous = $schedule->getLastAppliedCelsius();

        $last = $due[array_key_last($due)];
        $fresh = $this->isFresh($last, $now);
        // Ein verworfener Wert wurde nie gesetzt und darf nicht als erwartet gelten.
        $schedule->applied($now, $fresh ? $last->celsius : null);
        $this->schedules->save($schedule);

        if (!$fresh) {
            $this->logger->info('Umschaltpunkt verworfen: {moment} liegt zu lange zurück.', [
                'schedule' => $schedule->getName(),
                'moment' => $last->moment->format('c'),
                'celsius' => $last->celsius,
            ]);

            return 0;
        }

        return $this->apply($schedule, $last, $now, $previous);
    }

    /**
     * Setzt den Sollwert an allen Geräten, für die dieser Plan der speziellste ist.
     *
     * @param ?float $expected der zuletzt von diesem Plan gesetzte Wert, falls es einen gibt
     */
    private function apply(HeatingSchedule $schedule, SwitchPoint $point, \DateTimeImmutable $now, ?float $expected): int
    {
        $schedules = $this->schedules->findActiveFor($schedule->getProperty());
        $switched = 0;

        foreach ($this->devices->findForProperty($schedule->getProperty()) as $device) {
            if ($this->plan->forDevice($schedules, $device) !== $schedule) {
                continue;
            }

            $this->noticeCollision($schedule, $device, $now, $expected);

            // Kein eigener Weg in die Wohnung: derselbe Dienst wie bei jeder Aktion von
            // Hand, nur ohne Urheber — die Anwendung selbst hat geschaltet.
            $result = $this->control->setTargetTemperature(
                $device,
                $point->celsius,
                \sprintf('Zeitplan „%s"', $schedule->getName()),
            );

            if ($result->accepted) {
                ++$switched;
            }
        }

        return $switched;
    }

    /**
     * Merkt sich, wenn jemand anderes gegen den Plan geschaltet hat.
     *
     * In aller Regel ist das ein Wochenprogramm in der Anlage selbst. Die Anwendung kann
     * das nicht verhindern — aber sie kann es sagen, statt still dagegen zu arbeiten.
     *
     * Beim allerersten Schalten gibt es nichts zu vergleichen: Was vorher am Gerät stand,
     * hat dieser Plan nicht gesetzt.
     */
    private function noticeCollision(HeatingSchedule $schedule, SmartHomeDevice $device, \DateTimeImmutable $now, ?float $expected): void
    {
        if (null === $expected) {
            return;
        }

        $current = $this->targets->ofDevice($device);

        // Sollwerte liegen im Raster halber Grad; die Toleranz fängt nur Gleitkommarauschen ab.
        if (null !== $current && abs($current - $expected) > 0.05) {
            $schedule->noticedCollision($now);
            $this->schedules->save($schedule);

            $this->logger->warning('Der Zeitplan {schedule} wurde von anderer Seite überschrieben: erwartet {expected}, gelesen {current}.', [
                'schedule' => $schedule->getName(),
                'device' => $device->getName(),
                'expected' => $expected,
                'current' => $current,
            ]);
        }
    }

    private function isFresh(SwitchPoint $point, \DateTimeImmutable $now): bool
    {
        $window = Duration::seconds($this->settings->getDuration('schedule.catch_up'));

        return $point->moment->getTimestamp() + $window >= $now->getTimestamp();
    }
}
