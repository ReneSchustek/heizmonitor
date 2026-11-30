<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Service\Anomaly\TemperatureOutOfRangeDetector;
use App\Tests\Support\BuildsAnomalyInput;
use App\ValueObject\AnomalyPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Was für einen Gegenstand gilt: ob geprüft wird, ab wann und wie schwer.
 *
 * Der engste Geltungsbereich gewinnt. Sonst müsste man für eine Ausnahme die allgemeine
 * Regel abschalten — und verlöre sie überall.
 *
 * Eine abgeschaltete Regel erzeugt nichts. Wer eine nicht braucht, schaltet sie ab,
 * statt ihre Hinweise zu überlesen; überlesene Hinweise sind der Anfang davon, alle zu
 * überlesen.
 */
#[CoversClass(AnomalyPolicy::class)]
final class AnomalyPolicyTest extends TestCase
{
    use BuildsAnomalyInput;

    public function testWithoutARuleTheSettingApplies(): void
    {
        $policy = new AnomalyPolicy([], self::THRESHOLDS);

        self::assertTrue($policy->allows(AnomalyKind::BatteryLow));
        self::assertSame(15.0, $policy->thresholdFor(AnomalyKind::BatteryLow));
        self::assertSame(FindingSeverity::Notice, $policy->severityFor(AnomalyKind::BatteryLow));
    }

    public function testARuleOfTheRoomBeatsTheOneOfTheProperty(): void
    {
        $room = $this->anomalyRoom();
        $wide = $this->anomalyRule(AnomalyKind::TemperatureOutOfRange);
        $wide->setThreshold(3.0);
        $narrow = $this->anomalyRule(AnomalyKind::TemperatureOutOfRange, $room);
        $narrow->setThreshold(9.0);

        $policy = new AnomalyPolicy([$wide, $narrow], self::THRESHOLDS);

        self::assertSame(9.0, $policy->thresholdFor(AnomalyKind::TemperatureOutOfRange, $room));
        self::assertSame(3.0, $policy->thresholdFor(AnomalyKind::TemperatureOutOfRange));
    }

    public function testARuleOfTheDeviceBeatsTheOneOfItsRoom(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $forRoom = $this->anomalyRule(AnomalyKind::BatteryLow, $room);
        $forRoom->setSeverity(FindingSeverity::Info);
        $forDevice = $this->anomalyRule(AnomalyKind::BatteryLow, null, $device);
        $forDevice->setSeverity(FindingSeverity::Critical);

        $policy = new AnomalyPolicy([$forRoom, $forDevice], self::THRESHOLDS);

        self::assertSame(FindingSeverity::Critical, $policy->severityFor(AnomalyKind::BatteryLow, $room, $device));
        self::assertSame(FindingSeverity::Info, $policy->severityFor(AnomalyKind::BatteryLow, $room));
    }

    public function testARuleOfAnotherKindDoesNotApply(): void
    {
        $off = $this->anomalyRule(AnomalyKind::NightHeating);
        $off->setActive(false);

        $policy = new AnomalyPolicy([$off], self::THRESHOLDS);

        self::assertFalse($policy->allows(AnomalyKind::NightHeating));
        self::assertTrue($policy->allows(AnomalyKind::BatteryLow));
    }

    public function testADisabledRuleProducesNoObservation(): void
    {
        $room = $this->anomalyRoom();
        $off = $this->anomalyRule(AnomalyKind::TemperatureOutOfRange, $room);
        $off->setActive(false);

        $found = (new TemperatureOutOfRangeDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 26.0, 20.0)],
            rules: [$off],
        ));

        self::assertSame([], $found);
    }
}
