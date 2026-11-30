<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Entity\BillingDocumentValue;
use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Derselbe Wert an zwei Stellen des Dokuments, verschieden ausgewiesen.
 *
 * Ein Widerspruch im Dokument selbst. Steht der Gesamtbetrag auf Seite 1 anders als in
 * der Aufstellung auf Seite 3, ist eine der beiden Angaben falsch — und beide stehen in
 * demselben Papier.
 *
 * Nur einmalige Angaben. Eine Gerätenummer kommt achtmal vor und jedes Mal anders; das
 * ist keine Widersprüchlichkeit, sondern die Bauart der Abrechnung.
 */
final readonly class ContradictionCheck implements BillingCheck
{
    public function key(): string
    {
        return 'contradictions';
    }

    public function check(ReviewInput $input): array
    {
        $conflicting = [];
        $source = null;

        foreach (BillingField::cases() as $field) {
            if ($field->isRepeated()) {
                continue;
            }

            $found = $this->distinctValuesOf($input->valuesOf($field));

            if (\count($found) > 1) {
                $conflicting[] = $field;
                $source ??= $input->firstOf($field);
            }
        }

        if ([] === $conflicting) {
            return [new ReviewFinding($this->key(), FindingSeverity::Normal)];
        }

        return [new ReviewFinding(
            $this->key(),
            FindingSeverity::Critical,
            params: ['%count%' => (string) \count($conflicting)],
            labels: array_map(static fn (BillingField $field): string => $field->label(), $conflicting),
            source: $source,
        )];
    }

    /**
     * Die verschiedenen Ausprägungen eines Feldes.
     *
     * @param list<BillingDocumentValue> $values
     *
     * @return list<string>
     */
    private function distinctValuesOf(array $values): array
    {
        $found = [];

        foreach ($values as $value) {
            $raw = trim((string) $value->effectiveValue());

            if ('' !== $raw) {
                $found[$raw] = true;
            }
        }

        return array_keys($found);
    }
}
