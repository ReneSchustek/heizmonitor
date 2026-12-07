<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Enum\FindingSeverity;
use App\ValueObject\Change;
use App\ValueObject\Quantity;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Die Veränderung des Verbrauchs gegenüber der Vorperiode.
 *
 * Das Leitbeispiel: 313 Einheiten im einen, 643 im nächsten Abrechnungsjahr.
 * Die Prüfung stellt den Sprung fest — sie sagt nicht, woran er liegt. Ein milder Winter,
 * ein Schätzwert, ein Gerätewechsel und ein geändertes Heizverhalten sehen in dieser Zahl
 * gleich aus.
 *
 * Verglichen werden Tageswerte. Zwei verschieden lange Perioden roh
 * gegeneinanderzustellen ergäbe einen Sprung, der nur die Länge abbildet.
 */
final readonly class ConsumptionJumpCheck implements BillingCheck
{
    public function key(): string
    {
        return 'consumption_jump';
    }

    public function check(ReviewInput $input): array
    {
        $now = $input->consumption;
        $before = $input->previousConsumption;

        if (!$now instanceof Quantity || !$before instanceof Quantity || $before->isZero()) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        // Der Nullfall des Vorwerts ist oben ausgeschlossen; damit gibt es einen Prozentsatz.
        $days = max($input->period->days(), 1);
        $perDayBefore = $before->asNumber() / max($input->previousDays ?? $days, 1);
        $percent = (float) (new Change($perDayBefore, $now->asNumber() / $days))->percent();
        $params = ['%percent%' => (string) (int) round($percent)];
        $exceeded = abs($percent) >= $input->thresholds->consumptionJump;

        return [new ReviewFinding(
            $this->key(),
            $exceeded ? FindingSeverity::Remarkable : FindingSeverity::Normal,
            expectedQuantity: $before,
            actualQuantity: $now,
            params: $params,
        )];
    }
}
