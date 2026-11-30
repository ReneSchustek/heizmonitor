<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\CostForecast;
use App\ValueObject\Money;
use PHPUnit\Framework\TestCase;

/**
 * Die Kostenprognose — oder ihr Ausbleiben.
 *
 * Ohne vollständige Kostenstruktur wird nicht gerechnet. Ein Betrag auf halber Grundlage
 * sieht genauso überzeugend aus wie ein belastbarer und landet in einem Gespräch mit dem
 * Abrechner.
 */
final class CostForecastTest extends TestCase
{
    public function testARefusalCarriesItsReasonAndNoNumbers(): void
    {
        $forecast = CostForecast::refused('forecast.cost_refused.no_base_costs');

        self::assertFalse($forecast->isAvailable());
        self::assertFalse($forecast->spans());
        self::assertNull($forecast->lowest);
        self::assertNull($forecast->highest);
        self::assertNull($forecast->baseCosts);
        self::assertNull($forecast->previousConsumptionCosts);
        self::assertSame('forecast.cost_refused.no_base_costs', $forecast->refusal);
    }

    public function testASpanIsShownAsASpan(): void
    {
        $forecast = CostForecast::between(
            Money::of('980.00', 'EUR'),
            Money::of('1140.00', 'EUR'),
            Money::of('412.55', 'EUR'),
            Money::of('688.20', 'EUR'),
        );

        self::assertTrue($forecast->isAvailable());
        self::assertTrue($forecast->spans());
        self::assertNull($forecast->refusal);
        self::assertSame('412.55', $forecast->baseCosts?->amount);
    }

    public function testTwoEqualAmountsAreNoSpan(): void
    {
        $amount = Money::of('980.00', 'EUR');
        $forecast = CostForecast::between($amount, $amount, $amount, $amount);

        self::assertTrue($forecast->isAvailable());
        self::assertFalse($forecast->spans());
    }
}
