<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\SimulationHorizon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Zeiträume, über die simuliert wird.
 *
 * Es steht nur zur Auswahl, was es auch gibt. Ein Eintrag „bis zum Ende der laufenden
 * Abrechnungsperiode" ohne eine solche Periode verspricht etwas, das die Anwendung nicht
 * hält.
 */
#[CoversClass(SimulationHorizon::class)]
final class SimulationHorizonTest extends TestCase
{
    public function testEveryHorizonNamesItsOwnLabel(): void
    {
        self::assertSame('simulation.horizon.30t', SimulationHorizon::Next30Days->label());
        self::assertSame('simulation.horizon.periodenende', SimulationHorizon::UntilPeriodEnd->label());
        self::assertSame('simulation.horizon.frei', SimulationHorizon::Custom->label());
    }

    public function testOnlyThePeriodEndNeedsABillingPeriod(): void
    {
        self::assertTrue(SimulationHorizon::UntilPeriodEnd->needsBillingPeriod());
        self::assertFalse(SimulationHorizon::Next30Days->needsBillingPeriod());
        self::assertFalse(SimulationHorizon::Custom->needsBillingPeriod());
    }

    public function testWithoutABillingPeriodTheEntryIsGone(): void
    {
        $offered = SimulationHorizon::selectable(false);

        self::assertNotContains(SimulationHorizon::UntilPeriodEnd, $offered);
        self::assertContains(SimulationHorizon::Next30Days, $offered);
        self::assertCount(2, $offered);
    }

    public function testWithABillingPeriodEverythingIsOffered(): void
    {
        self::assertCount(3, SimulationHorizon::selectable(true));
    }
}
