<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Welche Pflichtangaben der Auswerter im Dokument nicht gefunden hat.
 *
 * Was fehlt, fehlt in jeder Prüfung darüber. Ohne Gesamtbetrag lässt sich weder die
 * Summe noch der Saldo nachrechnen; dieser Befund erklärt, warum die anderen schweigen.
 *
 * Ohne Dokument gibt es nichts zu vermissen. Eine von Hand angelegte Periode hat keine
 * Pflichtfelder eines Auswerters.
 */
final readonly class MissingFieldsCheck implements BillingCheck
{
    public function key(): string
    {
        return 'missing_fields';
    }

    public function check(ReviewInput $input): array
    {
        if (null === $input->document) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        $missing = array_values(array_filter(
            BillingField::required(),
            fn (BillingField $field): bool => null === $input->firstOf($field),
        ));

        if ([] === $missing) {
            return [new ReviewFinding($this->key(), FindingSeverity::Normal)];
        }

        return [new ReviewFinding(
            $this->key(),
            FindingSeverity::Remarkable,
            params: ['%count%' => (string) \count($missing)],
            labels: array_map(static fn (BillingField $field): string => $field->label(), $missing),
        )];
    }
}
