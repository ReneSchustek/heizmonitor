<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Anomaly;

use App\Entity\HeatingInterval;
use App\Entity\Room;
use App\Enum\AnomalyKind;
use App\Enum\Capability;
use App\Service\Anomaly\ActivityVersusConsumptionDetector;
use App\Service\Anomaly\AnomalyDetector;
use App\Service\Anomaly\BatteryLowDetector;
use App\Service\Anomaly\ConsumptionJumpDetector;
use App\Service\Anomaly\DeviceChangeInPeriodDetector;
use App\Service\Anomaly\DeviceUnreachableDetector;
use App\Service\Anomaly\EstimatedReadingDetector;
use App\Service\Anomaly\HeatingContinuouslyActiveDetector;
use App\Service\Anomaly\MissingMeasurementsDetector;
use App\Service\Anomaly\NightHeatingDetector;
use App\Service\Anomaly\TemperatureOutOfRangeDetector;
use App\Service\Anomaly\UnknownMeterDeviceDetector;
use App\Service\Anomaly\UnusuallyLongIntervalsDetector;
use App\Service\Anomaly\WindowOpenWhileHeatingDetector;
use App\Tests\Support\BuildsAnomalyInput;
use App\ValueObject\AnomalyInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Jede Regel lässt sich einzeln abschalten.
 *
 * Wer eine Regel nicht braucht, schaltet sie ab. Das ist der ehrlichere Weg, als ihre
 * Hinweise zu überlesen; überlesene Hinweise sind der Anfang davon, alle zu überlesen — und
 * dann fällt auch der eine wichtige durch.
 *
 * Jeder Fall benutzt dieselbe Ausgangslage wie der zugehörige Auslösefall. Bliebe eine Regel
 * hier stumm, weil ihre Eingaben gar nicht reichen, prüfte der Test nichts.
 */
#[CoversClass(TemperatureOutOfRangeDetector::class)]
#[CoversClass(HeatingContinuouslyActiveDetector::class)]
#[CoversClass(UnusuallyLongIntervalsDetector::class)]
#[CoversClass(DeviceUnreachableDetector::class)]
#[CoversClass(BatteryLowDetector::class)]
#[CoversClass(MissingMeasurementsDetector::class)]
#[CoversClass(NightHeatingDetector::class)]
#[CoversClass(WindowOpenWhileHeatingDetector::class)]
#[CoversClass(ConsumptionJumpDetector::class)]
#[CoversClass(EstimatedReadingDetector::class)]
#[CoversClass(DeviceChangeInPeriodDetector::class)]
#[CoversClass(UnknownMeterDeviceDetector::class)]
#[CoversClass(ActivityVersusConsumptionDetector::class)]
final class DisabledAnomalyRulesTest extends TestCase
{
    use BuildsAnomalyInput;

    /**
     * @return iterable<string, array{AnomalyKind}>
     */
    public static function kinds(): iterable
    {
        foreach (AnomalyKind::cases() as $kind) {
            // Die Selbstprüfungen bleiben außen vor: Sie beobachten die Anwendung und nicht
            // das Haus, und sie fragen dafür den Betrieb ab statt ein Wertobjekt.
            if (!$kind->watchesTheApplication()) {
                yield $kind->value => [$kind];
            }
        }
    }

    #[DataProvider('kinds')]
    public function testTheTriggeringCaseIsRecognisedAtAll(AnomalyKind $kind): void
    {
        self::assertNotSame([], $this->detectorFor($kind)->detect($this->triggeringInput($kind, true)));
    }

    #[DataProvider('kinds')]
    public function testADisabledRuleStaysSilent(AnomalyKind $kind): void
    {
        self::assertSame([], $this->detectorFor($kind)->detect($this->triggeringInput($kind, false)));
    }

    private function detectorFor(AnomalyKind $kind): AnomalyDetector
    {
        return match ($kind) {
            AnomalyKind::TemperatureOutOfRange => new TemperatureOutOfRangeDetector(),
            AnomalyKind::HeatingContinuouslyActive => new HeatingContinuouslyActiveDetector(),
            AnomalyKind::UnusuallyLongIntervals => new UnusuallyLongIntervalsDetector(),
            AnomalyKind::DeviceUnreachable => new DeviceUnreachableDetector(),
            AnomalyKind::BatteryLow => new BatteryLowDetector(),
            AnomalyKind::MissingMeasurements => new MissingMeasurementsDetector(),
            AnomalyKind::ConsumptionJump => new ConsumptionJumpDetector(),
            AnomalyKind::EstimatedReading => new EstimatedReadingDetector(),
            AnomalyKind::DeviceChangeInPeriod => new DeviceChangeInPeriodDetector(),
            AnomalyKind::UnknownMeterDevice => new UnknownMeterDeviceDetector(),
            AnomalyKind::NightHeating => new NightHeatingDetector(),
            AnomalyKind::WindowOpenWhileHeating => new WindowOpenWhileHeatingDetector(),
            AnomalyKind::ActivityVersusConsumption => new ActivityVersusConsumptionDetector(),
            AnomalyKind::CollectionStalled, AnomalyKind::AggregationOverdue,
            AnomalyKind::QueueGrowing => throw new \LogicException('Diese Art wird an ihrer Betriebsprüfung geprüft.'),
        };
    }

    /**
     * Eine Ausgangslage, in der diese Art anschlägt — mit der Regel an oder aus.
     */
    private function triggeringInput(AnomalyKind $kind, bool $active): AnomalyInput
    {
        $room = $this->anomalyRoom();
        $rule = $this->anomalyRule($kind);
        $rule->setActive($active);

        return match ($kind) {
            AnomalyKind::TemperatureOutOfRange => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, 26.0, 20.0)],
                rules: [$rule],
            ),
            AnomalyKind::HeatingContinuouslyActive => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, 22.0, 21.0)],
                intervals: [7 => [$this->anomalyInterval(
                    $this->anomalyDevice($room),
                    $room,
                    $this->anomalyMoment('-5 hours'),
                )]],
                rules: [$rule],
            ),
            AnomalyKind::UnusuallyLongIntervals => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, 22.0, 21.0)],
                intervals: [7 => $this->longHistory($room)],
                meanMinutes: [7 => 30.0],
                rules: [$rule],
            ),
            AnomalyKind::DeviceUnreachable => $this->anomalyInput(
                devices: [$this->anomalyDevice($room, contact: $this->anomalyMoment('-2 hours'))],
                rules: [$rule],
            ),
            AnomalyKind::BatteryLow => $this->anomalyInput(
                devices: [$this->anomalyDevice($room, capabilities: [Capability::BatteryRead], battery: 10)],
                rules: [$rule],
            ),
            AnomalyKind::MissingMeasurements => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, measuredAt: $this->anomalyMoment('-4 hours'))],
                rules: [$rule],
            ),
            AnomalyKind::ConsumptionJump => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, 21.0, 21.0)],
                billing: $this->anomalyBilling(consumptionChange: [7 => 70.0]),
                rules: [$rule],
            ),
            AnomalyKind::EstimatedReading => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, 21.0, 21.0)],
                billing: $this->anomalyBilling(estimated: [7 => true]),
                rules: [$rule],
            ),
            AnomalyKind::DeviceChangeInPeriod => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, 21.0, 21.0)],
                billing: $this->anomalyBilling(deviceChange: [7 => true]),
                rules: [$rule],
            ),
            AnomalyKind::UnknownMeterDevice => $this->anomalyInput(
                billing: $this->anomalyBilling(unknownDevices: ['12345']),
                rules: [$rule],
            ),
            AnomalyKind::NightHeating => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, 22.0, 21.0)],
                intervals: [7 => [$this->anomalyInterval(
                    $this->anomalyDevice($room),
                    $room,
                    new \DateTimeImmutable('2026-02-09 23:00:00'),
                    new \DateTimeImmutable('2026-02-10 01:00:00'),
                )]],
                rules: [$rule],
            ),
            AnomalyKind::WindowOpenWhileHeating => $this->windowInput($room, $rule->isActive()),
            AnomalyKind::ActivityVersusConsumption => $this->anomalyInput(
                tiles: [$this->anomalyTile($room, 21.0, 21.0)],
                billing: $this->anomalyBilling(divergence: [7 => 60.0]),
                rules: [$rule],
            ),
            AnomalyKind::CollectionStalled, AnomalyKind::AggregationOverdue,
            AnomalyKind::QueueGrowing => throw new \LogicException('Diese Art wird an ihrer Betriebsprüfung geprüft.'),
        };
    }

    private function windowInput(Room $room, bool $active): AnomalyInput
    {
        $device = $this->anomalyDevice($room, capabilities: [Capability::WindowRead]);
        $rule = $this->anomalyRule(AnomalyKind::WindowOpenWhileHeating);
        $rule->setActive($active);

        return $this->anomalyInput(
            devices: [$device],
            windowOpen: [3 => true],
            intervals: [7 => [$this->anomalyInterval($device, $room, $this->anomalyMoment('-30 minutes'))]],
            rules: [$rule],
        );
    }

    /**
     * Elf abgeschlossene Intervalle, das längste weit über dem Mittel.
     *
     * @return list<HeatingInterval>
     */
    private function longHistory(Room $room): array
    {
        $device = $this->anomalyDevice($room);
        $intervals = [];

        for ($step = 1; $step <= 10; ++$step) {
            $intervals[] = $this->anomalyInterval(
                $device,
                $room,
                $this->anomalyMoment(\sprintf('-%d hours', $step + 2)),
                $this->anomalyMoment(\sprintf('-%d hours -30 minutes', $step + 1)),
            );
        }

        $intervals[] = $this->anomalyInterval(
            $device,
            $room,
            $this->anomalyMoment('-150 minutes'),
            $this->anomalyMoment('-60 minutes'),
        );

        return $intervals;
    }
}
