<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\Money;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Ob der ausgewiesene Verteilerschlüssel zu den ausgewiesenen Beträgen passt.
 *
 * „70/30" ist eine Zusage, und sie lässt sich nachrechnen. Stehen daneben Beträge, die
 * ein anderes Verhältnis ergeben, passt eine der beiden Angaben nicht zur anderen.
 *
 * Der Schlüssel wird gelesen, nicht geraten. Aus „70 % nach Verbrauch, 30 % nach
 * Wohnfläche" wie aus „70/30" wird dieselbe Zahl; steht dort etwas anderes, sagt die
 * Prüfung, dass sie den Schlüssel nicht lesen konnte — und behauptet keinen.
 */
final readonly class DistributionKeyCheck implements BillingCheck
{
    /** Die beiden Anteile summieren sich auf hundert; alles andere ist kein Schlüssel. */
    private const int FULL = 100;

    public function key(): string
    {
        return 'distribution_key';
    }

    public function check(ReviewInput $input): array
    {
        $key = $input->textOf(BillingField::DistributionKey);
        $consumption = $input->moneyOf(BillingField::ConsumptionCosts);
        $total = $input->moneyOf(BillingField::TotalCosts);

        if (null === $key || !$consumption instanceof Money || !$total instanceof Money || $total->isZero()) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice)];
        }

        $share = $this->shareOf($key);

        if (null === $share) {
            return [new ReviewFinding($this->key(), FindingSeverity::Notice, params: ['%key%' => $key])];
        }

        $expected = $total->inRatio($share, self::FULL);
        $rounding = $input->thresholds->isRounding($consumption->minus($expected));

        return [new ReviewFinding(
            $this->key(),
            $rounding ? FindingSeverity::Normal : FindingSeverity::Remarkable,
            $expected,
            $consumption,
            params: ['%share%' => (string) $share, '%key%' => $key],
            source: $rounding ? null : $input->firstOf(BillingField::DistributionKey),
        )];
    }

    /**
     * Der Verbrauchsanteil in Prozent — die Zahl, die beim Wort „Verbrauch" steht, sonst die
     * erste von zwei Zahlen, die sich auf hundert summieren.
     *
     * @return ?positive-int
     */
    private function shareOf(string $key): ?int
    {
        if (1 !== preg_match('/(\d{1,3})\D+(\d{1,3})/', $key, $matches)) {
            return null;
        }

        $first = (int) $matches[1];
        $second = (int) $matches[2];

        if (self::FULL !== $first + $second) {
            return null;
        }

        // „30 % Grundkosten, 70 % Verbrauch" nennt den Verbrauch an zweiter Stelle.
        $named = $this->namedShare($key);
        $share = $named === $second ? $second : $first;

        return $share > 0 ? $share : null;
    }

    private function namedShare(string $key): ?int
    {
        $found = preg_match('/(\d{1,3})\s*%?\s*(?:nach\s+)?Verbrauch/iu', $key, $matches)
            || preg_match('/Verbrauch\p{L}*\W{0,5}(\d{1,3})/iu', $key, $matches);

        return $found ? (int) $matches[1] : null;
    }
}
