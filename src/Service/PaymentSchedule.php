<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\Payment;
use App\Entity\Unit;
use App\Repository\PaymentRepository;
use App\ValueObject\Money;
use App\ValueObject\PaymentSum;
use Symfony\Component\Clock\ClockInterface;

/**
 * Was in einem Zeitraum an Abschlägen fällig war.
 *
 * Ein Abschlag ist monatlich und wird am Monatsersten fällig. Für jeden Monat, dessen
 * Erster in den Zeitraum fällt, zählt der Satz, der an diesem Tag galt. Diese Regel lässt
 * sich von Hand nachrechnen, und darauf kommt es an: Eine Summe, die niemand nachrechnen
 * kann, hilft beim Prüfen einer Abrechnung nicht.
 *
 * Eine Änderung mitten im Monat gilt ab dem nächsten Ersten. So wird sie auch abgebucht;
 * anteilig zu rechnen erfände eine Zahlung, die so nie erfolgt ist.
 *
 * Lücken werden nicht überbrückt. Ein Monatserster ohne gültigen Satz zählt nicht mit
 * und wird genannt. Ihn mit dem Vormonat zu füllen sähe vollständig aus und wäre erfunden.
 *
 * Die Anteile werden mitsummiert, nicht verteilt. Wo ein Satz keinen Wasseranteil nennt,
 * wächst die Wassersumme nicht — sie bleibt die Summe des Genannten.
 */
final readonly class PaymentSchedule
{
    public function __construct(
        private PaymentRepository $payments,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Die Summe über eine Abrechnungsperiode — bei einer abgeschlossenen der Stand beim
     * Abschluss.
     */
    public function forPeriod(BillingPeriod $period): PaymentSum
    {
        return $period->getFrozenPayments() ?? $this->between($period->getUnit(), $period->getStartsOn(), $period->getEndsOn(), $period->getProperty()->getCurrency());
    }

    /**
     * Die Summe zwischen zwei Tagen — beide eingeschlossen.
     */
    public function between(Unit $unit, \DateTimeImmutable $from, \DateTimeImmutable $until, string $currency): PaymentSum
    {
        $total = Money::zero($currency);
        $water = Money::zero($currency);
        $heating = Money::zero($currency);
        $months = 0;
        $missing = [];

        foreach ($this->duesBetween($from, $until) as $due) {
            $payment = $this->payments->findCoveringDay($unit, $due);

            if (null === $payment) {
                $missing[] = $due;

                continue;
            }

            ++$months;
            $total = $total->plus($payment->getAmount());
            $water = $water->plus($payment->getWaterAmount() ?? Money::zero($currency));
            $heating = $heating->plus($payment->getHeatingAmount() ?? Money::zero($currency));
        }

        return new PaymentSum($total, $water, $heating, $months, $missing);
    }

    /**
     * Nimmt einen neuen Satz auf und beendet den bisherigen — kein Überschreiben.
     *
     * Der bisherige Satz endet am Tag vor dem neuen. Wer stattdessen den Betrag änderte,
     * machte die Vergangenheit falsch: Die Summe des letzten Jahres wäre danach eine andere,
     * ohne dass sich an der Vergangenheit etwas geändert hätte.
     *
     * Ein Satz, der weiter zurückreicht als der offene, beendet ihn nicht: Wer eine ältere
     * Zahlung nachträgt, will die jüngere nicht abschneiden.
     */
    public function replace(Payment $payment): void
    {
        $open = $this->payments->findOpenFor($payment->getUnit());

        if (null !== $open && $open !== $payment && $open->getValidFrom() < $payment->getValidFrom()) {
            $open->endAt($payment->getValidFrom()->modify('-1 day'));
            $this->payments->save($open);
        }

        $this->payments->save($payment);
    }

    /**
     * Der Satz, der heute gilt.
     */
    public function current(Unit $unit): ?Payment
    {
        return $this->payments->findCoveringDay($unit, $this->clock->now());
    }

    /**
     * Die Monatsersten im Zeitraum — die Tage, an denen ein Abschlag fällig wird.
     *
     * @return list<\DateTimeImmutable>
     */
    private function duesBetween(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $due = $from->setTime(0, 0)->modify('first day of this month');

        if ($due < $from->setTime(0, 0)) {
            $due = $due->modify('+1 month');
        }

        $last = $until->setTime(0, 0);
        $dues = [];

        while ($due <= $last) {
            $dues[] = $due;
            $due = $due->modify('+1 month');
        }

        return $dues;
    }
}
