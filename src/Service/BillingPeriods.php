<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use App\Repository\BillingPeriodRepository;
use App\ValueObject\BillingGap;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Abrechnungsperioden einer Einheit — anlegen, fortschreiben, Lücken benennen.
 *
 * Der Vorschlag ist ein Vorschlag. Die nächste Periode schließt an die letzte an und ist
 * gleich lang; das trifft den Regelfall und niemanden, der es anders hält. Wer andere
 * Termine hat, überschreibt sie im Formular.
 *
 * Die laufende Periode ist die, in die der heutige Tag fällt — nicht die zuletzt
 * angelegte. Wer eine Periode für das nächste Jahr vorbereitet, verschiebt damit nicht die
 * Gegenwart.
 *
 * Für das Objekt gilt eine Periode nur, wenn alle Einheiten dieselbe haben. Zwei
 * Wohnungen mit verschiedenen Stichtagen ergeben für das ganze Objekt keinen gemeinsamen
 * Zeitraum; einen davon zu nennen wäre für die andere falsch.
 */
final readonly class BillingPeriods
{
    public function __construct(
        private BillingPeriodRepository $periods,
        private ClockInterface $clock,
        private PaymentSchedule $payments,
    ) {
    }

    /**
     * Die Periode, die heute läuft — für eine Einheit.
     */
    public function currentFor(Unit $unit): ?BillingPeriod
    {
        return $this->periods->findCoveringDay($unit, $this->clock->now());
    }

    /**
     * Die Periode, die für das ganze Objekt gilt.
     *
     * Einheiten ohne eigene Periode bleiben außen vor: Sie widersprechen nicht, sie
     * schweigen. Widersprechen sich zwei erfasste Perioden, gibt es keine gemeinsame.
     */
    public function currentForProperty(Property $property): ?BillingPeriod
    {
        $today = $this->clock->now()->setTime(0, 0);
        $found = null;

        foreach ($this->periods->findForProperty($property) as $period) {
            if (!$period->covers($today)) {
                continue;
            }

            if (null !== $found && !$this->sameRange($found, $period)) {
                return null;
            }

            $found ??= $period;
        }

        return $found;
    }

    /**
     * Ob für dieses Objekt überhaupt eine Periode erfasst ist.
     *
     * Nicht zu verwechseln mit einer laufenden: Wer drei abgeschlossene Jahre führt, hat
     * Perioden — gerade nur keine offene. Wer beides gleichsetzt, sagt jemandem mit drei
     * erfassten Jahren, er habe noch keines angelegt.
     */
    public function anyForProperty(Property $property): bool
    {
        return $this->periods->hasAnyFor($property);
    }

    /**
     * Die Periode, die vor der laufenden lag — für das ganze Objekt.
     */
    public function previousForProperty(Property $property): ?BillingPeriod
    {
        $current = $this->currentForProperty($property);

        return null === $current ? null : $this->periods->findBefore($current);
    }

    /**
     * Die Periode vor dieser.
     */
    public function before(BillingPeriod $period): ?BillingPeriod
    {
        return $this->periods->findBefore($period);
    }

    /**
     * Der Vorschlag für die nächste Periode: gleiche Länge, direkt anschließend.
     *
     * Ohne vorherige Periode beginnt der Vorschlag heute und läuft ein Jahr — irgendwo muss
     * der erste Zeitraum anfangen, und ein Jahr ist der Regelfall.
     *
     * @return array{name: string, startsOn: \DateTimeImmutable, endsOn: \DateTimeImmutable}
     */
    public function suggestNext(Unit $unit): array
    {
        $latest = $this->periods->findLatestFor($unit);
        $start = null === $latest
            ? $this->clock->now()->setTime(0, 0)
            : $latest->getEndsOn()->modify('+1 day');

        $end = null === $latest
            ? $start->modify('+1 year')->modify('-1 day')
            : $start->modify(\sprintf('+%d days', $latest->days() - 1));

        return [
            'name' => \sprintf('%s/%s', $start->format('Y'), $end->format('Y')),
            'startsOn' => $start,
            'endsOn' => $end,
        ];
    }

    /**
     * Die Lücken zwischen den Perioden einer Einheit.
     *
     * @return list<BillingGap>
     */
    public function gapsFor(Unit $unit): array
    {
        $periods = array_reverse($this->periods->findForUnit($unit));
        $gaps = [];
        $previous = null;

        foreach ($periods as $period) {
            if (null !== $previous) {
                $expected = $previous->getEndsOn()->modify('+1 day');

                if ($period->getStartsOn() > $expected) {
                    $gaps[] = new BillingGap($expected, $period->getStartsOn()->modify('-1 day'));
                }
            }

            $previous = $period;
        }

        return $gaps;
    }

    /**
     * Ob ein Zeitraum als Periode taugt.
     *
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn nichts dagegen spricht
     */
    public function refusalFor(Unit $unit, \DateTimeImmutable $startsOn, \DateTimeImmutable $endsOn, ?int $ignore = null): ?string
    {
        if ($endsOn < $startsOn) {
            return 'billing.period.bad_range';
        }

        return $this->periods->overlaps($unit, $startsOn, $endsOn, $ignore) ? 'billing.period.overlaps' : null;
    }

    public function close(BillingPeriod $period): void
    {
        $period->freezePayments($this->payments->forPeriod($period));
        $period->close($this->clock->now());
        $this->periods->save($period);
    }

    public function reopen(BillingPeriod $period): void
    {
        $period->reopen();
        $this->periods->save($period);
    }

    /**
     * Ob zwei Perioden denselben Zeitraum umfassen.
     */
    private function sameRange(BillingPeriod $left, BillingPeriod $right): bool
    {
        return $left->getStartsOn() == $right->getStartsOn() && $left->getEndsOn() == $right->getEndsOn();
    }
}
