<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Entity\MeterReading;
use App\Enum\FindingSeverity;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Wie viele Ablesungen der Periode geschätzt sind.
 *
 * Ein Schätzwert ist kein Fehler. Er kommt vor, wenn niemand aufgemacht hat. Er ist aber
 * die häufigste Erklärung für einen Sprung zwischen zwei Perioden — und wer den Anteil nicht
 * kennt, sucht die Ursache anderswo.
 *
 * Die Schwelle ist eine Einstellung. Bei acht Geräten ist ein Schätzwert etwas anderes
 * als bei zweien; was viel ist, hängt am Haus und nicht am Programm.
 */
final readonly class EstimateCheck implements BillingCheck
{
    public function key(): string
    {
        return 'estimates';
    }

    public function check(ReviewInput $input): array
    {
        if ([] === $input->readings) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        $estimated = \count(array_filter($input->readings, static fn (MeterReading $r): bool => $r->isEstimated()));
        $share = (int) round($estimated / \count($input->readings) * 100);

        $params = [
            '%count%' => (string) $estimated,
            '%total%' => (string) \count($input->readings),
            '%share%' => (string) $share,
        ];

        if (0 === $estimated) {
            return [new ReviewFinding($this->key(), FindingSeverity::Normal, params: $params)];
        }

        return [new ReviewFinding(
            $this->key(),
            $share >= $input->thresholds->estimateShare ? FindingSeverity::Remarkable : FindingSeverity::Info,
            params: $params,
        )];
    }
}
