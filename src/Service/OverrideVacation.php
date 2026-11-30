<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Enum\ControlGroupState;
use App\Enum\OverrideKind;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;

/**
 * Der Urlaubszeitraum in der Anlage, für die Dauer eines Urlaubs.
 *
 * Die Anlage kennt Urlaub selbst. Steht er dort, hält sich ihr eigener Zeitplan daran,
 * und in ihrer Oberfläche ist er als Urlaub zu sehen. Wo die Anlage das nicht kann, bleibt
 * es beim Nachsetzen — der Urlaub hält dann trotzdem, nur unsichtbar für die Anlage.
 *
 * Ein Zeitraum ohne Jahr kehrt jedes Jahr wieder. Nach dem Ende wird er ausgetragen,
 * und ein gescheitertes Austragen wird stündlich wiederholt, eine Woche lang. Danach steht
 * ein Hinweis da: Dann muss jemand in der Anlage nachsehen.
 */
#[WithMonologChannel('control')]
final readonly class OverrideVacation
{
    /** So lange nach dem Ende wird noch ausgetragen. */
    private const string WITHDRAW_WINDOW = '-7 days';

    /** Der Abstand zwischen zwei Versuchen des Austragens. */
    private const string WITHDRAW_PAUSE = '-1 hour';

    public function __construct(
        private HeatingControlService $control,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Trägt den Zeitraum an den Geräten ein, die ihn annehmen. Nur für einen Urlaub mit
     * festem Wert: Die Anlage führt eine Temperatur, keine Verstellung.
     *
     * @param list<SmartHomeDevice> $devices
     */
    public function enter(TemporaryOverride $override, array $devices): void
    {
        $celsius = $override->getCelsius();

        if (OverrideKind::Vacation !== $override->getKind() || null === $celsius) {
            return;
        }

        $zone = new \DateTimeZone($override->getProperty()->getTimezone());
        $result = $this->control->enterVacation(
            $devices,
            $override->getStartsAt()->setTimezone($zone),
            $override->getEndsAt()->setTimezone($zone),
            $celsius,
            \sprintf('Urlaub %s', $override->getName()),
            $override->getActor(),
        );

        if (null !== $result->group) {
            $override->vacationEntered($result->group);
        }
    }

    /**
     * Sieht einmal nach, wie das Eintragen ausgegangen ist, und meldet einen Teilerfolg.
     */
    public function review(TemporaryOverride $override): void
    {
        $group = $override->getVacationBy();

        if (null === $group || $override->isVacationReviewed() || !$group->getState()->isFinished()) {
            return;
        }

        $override->vacationReviewed();

        if (ControlGroupState::Completed !== $group->getState()) {
            $override->note('override.notice.vacation_partly');
        }
    }

    /**
     * Trägt den Zeitraum wieder aus.
     *
     * @return bool ob ein Austragen beauftragt wurde
     */
    public function withdraw(TemporaryOverride $override, \DateTimeImmutable $now): bool
    {
        $entered = $override->getVacationBy();
        $previous = $override->getVacationWithdrawnBy();

        if (null === $entered || !$entered->getState()->isFinished()) {
            return false;
        }

        if (null !== $previous && !$this->worthRepeating($override, $previous->getState(), $previous->getFinishedAt(), $now)) {
            return false;
        }

        $result = $this->control->withdrawVacation($entered, \sprintf('Ende des Urlaubs %s', $override->getName()), $override->getActor());

        if (null === $result->group) {
            return false;
        }

        $override->vacationWithdrawalOrdered($result->group);

        return true;
    }

    private function worthRepeating(TemporaryOverride $override, ControlGroupState $state, ?\DateTimeImmutable $finishedAt, \DateTimeImmutable $now): bool
    {
        if (!$state->isFinished() || null === $finishedAt || $finishedAt > $now->modify(self::WITHDRAW_PAUSE)) {
            return false;
        }

        if ($override->getEndsAt() > $now->modify(self::WITHDRAW_WINDOW)) {
            return true;
        }

        // Eine Woche ohne Erfolg: Die Anlage kennt das Gerät nicht mehr, oder jemand hat den
        // Zeitraum dort von Hand geändert. Der Hinweis kommt einmal, nicht stündlich.
        if ('override.notice.vacation_left' !== $override->getNotice()) {
            $override->note('override.notice.vacation_left');
            $this->logger->error('Der Urlaubszeitraum {override} ließ sich nicht austragen und kehrt in der Anlage jedes Jahr wieder.', [
                'override' => $override->getName(),
                'property' => $override->getProperty()->getName(),
            ]);
        }

        return false;
    }
}
