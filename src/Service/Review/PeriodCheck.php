<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Der Abrechnungszeitraum des Dokuments gegen die angelegte Periode — taggenau.
 *
 * Ein Tag Unterschied ist einer zu viel. Wer eine Abrechnung über 366 Tage gegen eine
 * Periode über 365 stellt, vergleicht am Ende Verbräuche verschiedener Zeiträume und hält
 * den Unterschied für Verhalten.
 *
 * Die Abweichung steht in Tagen. „Beginnt drei Tage früher" ist eine Auskunft, mit der
 * jemand etwas anfangen kann; zwei Datumsangaben nebeneinander sind es nicht.
 */
final readonly class PeriodCheck implements BillingCheck
{
    public function key(): string
    {
        return 'period';
    }

    public function check(ReviewInput $input): array
    {
        $start = $input->dateOf(BillingField::PeriodStart);
        $end = $input->dateOf(BillingField::PeriodEnd);

        if (!$start instanceof \DateTimeImmutable || !$end instanceof \DateTimeImmutable) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        $startOffset = $this->daysBetween($input->period->getStartsOn(), $start);
        $endOffset = $this->daysBetween($input->period->getEndsOn(), $end);

        if (0 === $startOffset && 0 === $endOffset) {
            return [new ReviewFinding($this->key(), FindingSeverity::Normal)];
        }

        return [new ReviewFinding(
            $this->key(),
            FindingSeverity::Critical,
            params: ['%start%' => (string) $startOffset, '%end%' => (string) $endOffset],
            source: $input->firstOf(BillingField::PeriodStart) ?? $input->firstOf(BillingField::PeriodEnd),
        )];
    }

    /**
     * Wie viele Tage der zweite Tag hinter dem ersten liegt — negativ, wenn er davor liegt.
     */
    private function daysBetween(\DateTimeImmutable $expected, \DateTimeImmutable $actual): int
    {
        $difference = $expected->setTime(0, 0)->diff($actual->setTime(0, 0));

        return (int) $difference->days * (1 === $difference->invert ? -1 : 1);
    }
}
