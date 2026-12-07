<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Anomaly;

use App\Entity\HeatingInterval;
use App\Enum\AnomalyKind;
use App\Enum\Capability;
use App\Service\Anomaly\BatteryLowDetector;
use App\Service\Anomaly\DeviceUnreachableDetector;
use App\Service\Anomaly\HeatingContinuouslyActiveDetector;
use App\Service\Anomaly\MissingMeasurementsDetector;
use App\Service\Anomaly\NightHeatingDetector;
use App\Service\Anomaly\TemperatureOutOfRangeDetector;
use App\Service\Anomaly\UnusuallyLongIntervalsDetector;
use App\Service\Anomaly\WindowOpenWhileHeatingDetector;
use App\Tests\Support\BuildsAnomalyInput;
use App\ValueObject\AnomalyBilling;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Regeln, die an Messreihen und Geräten hängen.
 *
 * Jede Regel wird beidseitig geprüft: einmal knapp über der Schwelle und einmal knapp
 * darunter. Eine Regel, die nur im Auslösefall geprüft ist, könnte genauso gut immer
 * auslösen — und ein Regelwerk, das täglich meldet, wird nach einer Woche übersehen.
 *
 * Keine Regel diagnostiziert. Sie liefert Zahlen; der Text daneben nennt Möglichkeiten.
 */
#[CoversClass(TemperatureOutOfRangeDetector::class)]
#[CoversClass(HeatingContinuouslyActiveDetector::class)]
#[CoversClass(UnusuallyLongIntervalsDetector::class)]
#[CoversClass(DeviceUnreachableDetector::class)]
#[CoversClass(BatteryLowDetector::class)]
#[CoversClass(MissingMeasurementsDetector::class)]
#[CoversClass(NightHeatingDetector::class)]
#[CoversClass(WindowOpenWhileHeatingDetector::class)]
#[CoversClass(AnomalyInput::class)]
#[CoversClass(AnomalyBilling::class)]
#[CoversClass(AnomalyObservation::class)]
final class LiveAnomalyDetectorsTest extends TestCase
{
    use BuildsAnomalyInput;

    public function testTemperatureFarFromTheTargetIsReported(): void
    {
        $room = $this->anomalyRoom();
        $found = (new TemperatureOutOfRangeDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 26.0, 20.0)],
        ));

        self::assertCount(1, $found);
        self::assertSame(AnomalyKind::TemperatureOutOfRange, $found[0]->kind);
        self::assertSame(6.0, $found[0]->values['%deviation%']);
        self::assertSame($room, $found[0]->room);
    }

    public function testTemperatureNearTheTargetIsNotReported(): void
    {
        $found = (new TemperatureOutOfRangeDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($this->anomalyRoom(), 22.0, 20.0)],
        ));

        self::assertSame([], $found);
    }

    public function testAStaleReadingIsNoAnomalyOfNow(): void
    {
        // Dass es vor drei Stunden kalt war, ist keine Auffälligkeit von jetzt. Dafür gibt
        // es die Regel über fehlende Messwerte.
        $found = (new TemperatureOutOfRangeDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($this->anomalyRoom(), 26.0, 20.0, stale: true)],
        ));

        self::assertSame([], $found);
    }

    public function testHeatingRunningLongerThanTheThresholdIsReported(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new HeatingContinuouslyActiveDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => [$this->anomalyInterval($device, $room, $this->anomalyMoment('-5 hours'))]],
        ));

        self::assertCount(1, $found);
        self::assertSame('5', $found[0]->values['%hours%']);
        self::assertSame('4', $found[0]->values['%threshold%']);
    }

    public function testHeatingRunningBrieflyIsNotReported(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new HeatingContinuouslyActiveDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => [$this->anomalyInterval($device, $room, $this->anomalyMoment('-1 hour'))]],
        ));

        self::assertSame([], $found);
    }

    public function testAnIntervalFarAboveTheOwnMeanIsReported(): void
    {
        $found = (new UnusuallyLongIntervalsDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($this->anomalyRoom(), 22.0, 21.0)],
            intervals: [7 => $this->finishedIntervals(90)],
            meanMinutes: [7 => 30.0],
        ));

        self::assertCount(1, $found);
        self::assertSame('90', $found[0]->values['%minutes%']);
        self::assertSame('300', $found[0]->values['%share%']);
    }

    public function testAnIntervalNearTheOwnMeanIsNotReported(): void
    {
        $found = (new UnusuallyLongIntervalsDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($this->anomalyRoom(), 22.0, 21.0)],
            intervals: [7 => $this->finishedIntervals(45)],
            meanMinutes: [7 => 30.0],
        ));

        self::assertSame([], $found);
    }

    public function testWithoutEnoughHistoryNothingIsReported(): void
    {
        // Ein Mittel aus einem einzigen Intervall ist keine Erfahrung, sondern Zufall; der
        // Wächter verlangt zehn abgeschlossene.
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new UnusuallyLongIntervalsDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => [$this->anomalyInterval(
                $device,
                $room,
                $this->anomalyMoment('-3 hours'),
                $this->anomalyMoment('-90 minutes'),
            )]],
            meanMinutes: [7 => 30.0],
        ));

        self::assertSame([], $found);
    }

    public function testADeviceWithoutContactIsReported(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room, contact: $this->anomalyMoment('-2 hours'));
        $found = (new DeviceUnreachableDetector())->detect($this->anomalyInput(devices: [$device]));

        self::assertCount(1, $found);
        self::assertSame('120', $found[0]->values['%minutes%']);
        self::assertSame($device, $found[0]->device);
    }

    public function testARecentlySeenDeviceIsNotReported(): void
    {
        $device = $this->anomalyDevice($this->anomalyRoom(), contact: $this->anomalyMoment('-10 minutes'));
        $found = (new DeviceUnreachableDetector())->detect($this->anomalyInput(devices: [$device]));

        self::assertSame([], $found);
    }

    public function testALowBatteryIsReported(): void
    {
        $device = $this->anomalyDevice(
            $this->anomalyRoom(),
            capabilities: [Capability::BatteryRead],
            battery: 10,
        );
        $found = (new BatteryLowDetector())->detect($this->anomalyInput(devices: [$device]));

        self::assertCount(1, $found);
        self::assertSame('10', $found[0]->values['%battery%']);
    }

    public function testAFullBatteryIsNotReported(): void
    {
        $device = $this->anomalyDevice(
            $this->anomalyRoom(),
            capabilities: [Capability::BatteryRead],
            battery: 80,
        );

        self::assertSame([], (new BatteryLowDetector())->detect($this->anomalyInput(devices: [$device])));
    }

    public function testADeviceWithoutBatteryReadingIsNotReported(): void
    {
        // Ein Gerät am Netz hat keinen niedrigen Ladestand — es hat gar keinen.
        $device = $this->anomalyDevice($this->anomalyRoom(), battery: 10);

        self::assertSame([], (new BatteryLowDetector())->detect($this->anomalyInput(devices: [$device])));
    }

    public function testARoomWithoutRecentMeasurementsIsReported(): void
    {
        $found = (new MissingMeasurementsDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($this->anomalyRoom(), measuredAt: $this->anomalyMoment('-4 hours'))],
        ));

        self::assertCount(1, $found);
        self::assertSame('240', $found[0]->values['%minutes%']);
    }

    public function testAFreshlyMeasuredRoomIsNotReported(): void
    {
        $found = (new MissingMeasurementsDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($this->anomalyRoom(), measuredAt: $this->anomalyMoment('-30 minutes'))],
        ));

        self::assertSame([], $found);
    }

    public function testARoomWithoutADeviceIsNotReported(): void
    {
        // Ohne Gerät fehlen keine Messwerte — es misst schlicht niemand.
        $found = (new MissingMeasurementsDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($this->anomalyRoom(), measuredAt: $this->anomalyMoment('-4 hours'), devices: 0)],
        ));

        self::assertSame([], $found);
    }

    public function testHeatingAtNightIsReported(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new NightHeatingDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => [$this->anomalyInterval(
                $device,
                $room,
                new \DateTimeImmutable('2026-02-09 23:00:00'),
                new \DateTimeImmutable('2026-02-10 01:00:00'),
            )]],
        ));

        self::assertCount(1, $found);
        self::assertSame('120', $found[0]->values['%minutes%']);
    }

    public function testTheNightIsTheNightOfTheProperty(): void
    {
        // 00:00 bis 02:00 Uhr in Berlin. In UTC wäre das 22 bis 24 Uhr und nur zur Hälfte Nacht.
        self::assertSame('120', $this->nightMinutesBetween('2026-07-09T22:00:00Z', '2026-07-10T00:00:00Z'));
    }

    public function testEarlyMorningAfterTheNightIsNotCounted(): void
    {
        // 05:00 bis 07:00 Uhr in Berlin. In UTC wäre das 03 bis 05 Uhr und ganz Nacht.
        $room = $this->anomalyRoom();
        $found = (new NightHeatingDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => [$this->anomalyInterval(
                $this->anomalyDevice($room),
                $room,
                new \DateTimeImmutable('2026-07-10T03:00:00Z'),
                new \DateTimeImmutable('2026-07-10T05:00:00Z'),
            )]],
        ));

        self::assertSame([], $found);
    }

    public function testTheRepeatedHourOfTheClockChangeCountsAsLivedTime(): void
    {
        // 01:00 bis 04:00 Uhr auf der Wanduhr, aber vier Stunden gelebte Zeit.
        self::assertSame('240', $this->nightMinutesBetween('2026-10-24T23:00:00Z', '2026-10-25T03:00:00Z'));
    }

    private function nightMinutesBetween(string $start, string $end): string
    {
        $room = $this->anomalyRoom();
        $found = (new NightHeatingDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => [$this->anomalyInterval(
                $this->anomalyDevice($room),
                $room,
                new \DateTimeImmutable($start),
                new \DateTimeImmutable($end),
            )]],
        ));

        self::assertCount(1, $found);

        return (string) $found[0]->values['%minutes%'];
    }

    public function testHeatingDuringTheDayIsNotReportedAsNightHeating(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new NightHeatingDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => [$this->anomalyInterval(
                $device,
                $room,
                new \DateTimeImmutable('2026-02-10 08:00:00'),
                new \DateTimeImmutable('2026-02-10 09:00:00'),
            )]],
        ));

        self::assertSame([], $found);
    }

    public function testHeatingWithAReportedOpenWindowIsReported(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room, capabilities: [Capability::WindowRead]);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$device],
            windowOpen: [3 => true],
            intervals: [7 => [$this->anomalyInterval($device, $room, $this->anomalyMoment('-30 minutes'))]],
        ));

        self::assertCount(1, $found);
        self::assertSame('30', $found[0]->values['%minutes%']);
        self::assertNull($found[0]->variant);
    }

    public function testTheWindowContactOfTheRoomReportsTheOpenWindow(): void
    {
        $room = $this->anomalyRoom();
        $regulator = $this->anomalyDevice($room, capabilities: [Capability::WindowRead, Capability::TemperatureTarget]);
        $contact = $this->anomalyDevice($room, 'Fenster', 4, [Capability::WindowRead, Capability::BatteryRead]);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$regulator, $contact],
            windowOpen: [3 => false, 4 => true],
            intervals: [7 => [$this->anomalyInterval($regulator, $room, $this->anomalyMoment('-30 minutes'))]],
        ));

        self::assertCount(1, $found);
        self::assertSame('Thermostat', $found[0]->values['%device%']);
        self::assertNull($found[0]->variant);
    }

    public function testAClosedContactOutweighsTheRegulatorsOwnGuess(): void
    {
        // Der Regler regelt auch bei einem Temperatursturz herunter. Sieht der Kontakt das
        // Fenster zu, ist von keinem offenen Fenster die Rede.
        $room = $this->anomalyRoom();
        $regulator = $this->anomalyDevice($room, capabilities: [Capability::WindowRead, Capability::TemperatureTarget]);
        $contact = $this->anomalyDevice($room, 'Fenster', 4, [Capability::WindowRead, Capability::BatteryRead]);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$regulator, $contact],
            windowOpen: [3 => true, 4 => false],
            intervals: [7 => [$this->anomalyInterval($regulator, $room, $this->anomalyMoment('-30 minutes'))]],
        ));

        self::assertSame([], $found);
    }

    public function testWithoutAWindowContactNoWindowIsClaimed(): void
    {
        // Ohne Kontakt keine Aussage über ein Fenster. „Fenster offen" wäre eine Diagnose;
        // gemessen ist ein Temperaturabfall bei laufender Heizung — und so heißt der Satz.
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$device],
            windowOpen: [3 => null],
            intervals: [7 => [$this->anomalyInterval(
                $device,
                $room,
                $this->anomalyMoment('-30 minutes'),
                temperatureStart: 21.5,
                temperatureEnd: 19.0,
            )]],
        ));

        self::assertCount(1, $found);
        self::assertSame(WindowOpenWhileHeatingDetector::FALLING, $found[0]->variant);
        self::assertSame(2.5, $found[0]->values['%drop%']);
        self::assertArrayNotHasKey('%window%', $found[0]->values);
    }

    public function testWithoutATemperatureDropNothingIsClaimedAtAll(): void
    {
        // Eine laufende Heizung allein ist keine Auffälligkeit — dafür gibt es die Regel
        // über dauerhaft aktive Heizungen.
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$device],
            windowOpen: [3 => null],
            intervals: [7 => [$this->anomalyInterval(
                $device,
                $room,
                $this->anomalyMoment('-30 minutes'),
                temperatureStart: 19.0,
                temperatureEnd: 21.5,
            )]],
        ));

        self::assertSame([], $found);
    }

    public function testWithoutMeasuredTemperaturesNothingIsClaimed(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$device],
            windowOpen: [3 => null],
            intervals: [7 => [$this->anomalyInterval($device, $room, $this->anomalyMoment('-30 minutes'))]],
        ));

        self::assertSame([], $found);
    }

    public function testAClosedWindowIsNotReportedAsAnOpenOne(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room, capabilities: [Capability::WindowRead]);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$device],
            windowOpen: [3 => false],
            intervals: [7 => [$this->anomalyInterval($device, $room, $this->anomalyMoment('-30 minutes'))]],
        ));

        self::assertSame([], $found);
    }

    public function testADeviceThatNeverReportedIsNotCalledUnreachable(): void
    {
        // Ohne je einen Kontakt gibt es keine Zeit ohne Kontakt. Ein neu übernommenes Gerät
        // wäre sonst von der ersten Minute an eine Störung.
        $device = $this->anomalyDevice($this->anomalyRoom());

        self::assertSame([], (new DeviceUnreachableDetector())->detect($this->anomalyInput(devices: [$device])));
    }

    public function testASwitchedOffDeviceIsNotCalledUnreachable(): void
    {
        $device = $this->anomalyDevice(
            $this->anomalyRoom(),
            contact: $this->anomalyMoment('-2 hours'),
            active: false,
        );

        self::assertSame([], (new DeviceUnreachableDetector())->detect($this->anomalyInput(devices: [$device])));
    }

    public function testAFinishedIntervalIsNoRunningOne(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $found = (new HeatingContinuouslyActiveDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => [
                $this->anomalyInterval(
                    $device,
                    $room,
                    $this->anomalyMoment('-9 hours'),
                    $this->anomalyMoment('-1 hour'),
                ),
                $this->anomalyInterval($device, $room, $this->anomalyMoment('-5 hours')),
            ]],
        ));

        // Das beendete Intervall dauerte acht Stunden — gemeint ist trotzdem das laufende.
        self::assertCount(1, $found);
        self::assertSame('5', $found[0]->values['%hours%']);
    }

    public function testAHistoryOfOnlyRunningIntervalsGivesNoComparison(): void
    {
        // Ein laufendes Intervall hat noch keine Dauer; es mit einem Mittel zu vergleichen
        // hieße, eine Zeit zu bewerten, die noch nicht vorbei ist.
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $running = [];

        for ($step = 1; $step <= 11; ++$step) {
            $running[] = $this->anomalyInterval($device, $room, $this->anomalyMoment(\sprintf('-%d hours', $step)));
        }

        $found = (new UnusuallyLongIntervalsDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => $running],
            meanMinutes: [7 => 30.0],
        ));

        self::assertSame([], $found);
    }

    public function testARunningIntervalDoesNotCountAsTheLongestOne(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);
        $intervals = $this->finishedIntervals(45);
        $intervals[] = $this->anomalyInterval($device, $room, $this->anomalyMoment('-10 hours'));

        $found = (new UnusuallyLongIntervalsDetector())->detect($this->anomalyInput(
            tiles: [$this->anomalyTile($room, 22.0, 21.0)],
            intervals: [7 => $intervals],
            meanMinutes: [7 => 30.0],
        ));

        self::assertSame([], $found);
    }

    public function testAnOpenWindowWithoutHeatingIsNotReported(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room, capabilities: [Capability::WindowRead]);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$device],
            windowOpen: [3 => true],
            intervals: [7 => [$this->anomalyInterval(
                $device,
                $room,
                $this->anomalyMoment('-2 hours'),
                $this->anomalyMoment('-1 hour'),
            )]],
        ));

        self::assertSame([], $found);
    }

    public function testAShortOverlapOfWindowAndHeatingIsNotReported(): void
    {
        // Wer lüftet und dabei kurz weiterheizt, bekommt keinen Hinweis. Ein Regelwerk, das
        // jedes Stoßlüften meldet, wird nach einer Woche übersehen.
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room, capabilities: [Capability::WindowRead]);
        $found = (new WindowOpenWhileHeatingDetector())->detect($this->anomalyInput(
            devices: [$device],
            windowOpen: [3 => true],
            intervals: [7 => [$this->anomalyInterval($device, $room, $this->anomalyMoment('-2 minutes'))]],
        ));

        self::assertSame([], $found);
    }

    /**
     * Elf abgeschlossene Intervalle — genug Erfahrung, das längste mit der gesuchten Dauer.
     *
     * @return list<HeatingInterval>
     */
    private function finishedIntervals(int $longestMinutes): array
    {
        $room = $this->anomalyRoom();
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
            $this->anomalyMoment(\sprintf('-%d minutes', $longestMinutes + 60)),
            $this->anomalyMoment('-60 minutes'),
        );

        return $intervals;
    }
}
