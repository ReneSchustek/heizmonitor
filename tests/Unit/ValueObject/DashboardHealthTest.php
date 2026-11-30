<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\HealthLevel;
use App\ValueObject\BatteryWarning;
use App\ValueObject\DashboardHealth;
use App\ValueObject\SystemState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Der Gesamtzustand darf nie „in Ordnung" sagen, wenn die Abfrage steht.
 */
#[CoversClass(DashboardHealth::class)]
final class DashboardHealthTest extends TestCase
{
    public function testAQuietPlantIsFine(): void
    {
        $health = DashboardHealth::of(new SystemState(2, 2), 0);

        self::assertSame(HealthLevel::Fine, $health->level);
        self::assertSame(0, $health->openPoints);
    }

    public function testAStalledPollIsAtLeastANotice(): void
    {
        $health = DashboardHealth::of(new SystemState(2, 2, overdue: true), 0);

        self::assertSame(HealthLevel::Notice, $health->level);
        self::assertSame(1, $health->openPoints);
    }

    public function testAnOpenAnomalyIsANotice(): void
    {
        self::assertSame(HealthLevel::Notice, DashboardHealth::of(new SystemState(2, 2), 3)->level);
    }

    public function testNothingConnectedYetIsANoticeAndNotFine(): void
    {
        $health = DashboardHealth::of(new SystemState(0, 0), 0);

        self::assertSame(HealthLevel::Notice, $health->level);
        self::assertSame(['setup' => 1], $health->reasons);
    }

    public function testABrokenConnectionOutranksEverything(): void
    {
        $broken = self::createStub(SmartHomeConnection::class);
        $battery = new BatteryWarning(self::createStub(SmartHomeDevice::class), 12);

        $health = DashboardHealth::of(new SystemState(2, 2, null, true, [$broken], [$battery]), 2);

        self::assertSame(HealthLevel::Fault, $health->level);
        self::assertSame(5, $health->openPoints);
        self::assertSame(['connections' => 1, 'stalled' => 1, 'batteries' => 1, 'anomalies' => 2], $health->reasons);
    }
}
