<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Automation;

use App\Enum\AutomationTriggerKind;
use App\Enum\Capability;
use App\Service\Automation\AbsenceTrigger;
use App\Service\Automation\DeviceUnreachableTrigger;
use App\Service\Automation\SunriseTrigger;
use App\Service\Automation\SunsetTrigger;
use App\Service\Automation\TemperatureAboveTrigger;
use App\Service\Automation\TemperatureBelowTrigger;
use App\Service\Automation\TimeTrigger;
use App\Service\Automation\WindowClosedTrigger;
use App\Service\Automation\WindowOpenTrigger;
use App\Tests\Support\BuildsAutomationInput;
use App\ValueObject\AutomationInput;
use App\ValueObject\TriggerMatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die neun Auslöser.
 *
 * Jeder wird beidseitig geprüft: einmal so, dass er auslöst, und einmal so, dass er es
 * nicht tut. Ein Auslöser, der nur im Auslösefall geprüft ist, könnte genauso gut immer
 * auslösen — und dann greift die Anwendung ohne Grund in eine bewohnte Wohnung.
 *
 * Auch das Nichtauslösen trägt eine Beobachtung. Wer wissen will, warum eine Automation
 * schweigt, findet die Antwort nur dort.
 */
#[CoversClass(AutomationInput::class)]
#[CoversClass(TriggerMatch::class)]
#[CoversClass(TimeTrigger::class)]
#[CoversClass(TemperatureAboveTrigger::class)]
#[CoversClass(TemperatureBelowTrigger::class)]
#[CoversClass(AbsenceTrigger::class)]
#[CoversClass(WindowOpenTrigger::class)]
#[CoversClass(WindowClosedTrigger::class)]
#[CoversClass(DeviceUnreachableTrigger::class)]
#[CoversClass(SunriseTrigger::class)]
#[CoversClass(SunsetTrigger::class)]
final class AutomationTriggersTest extends TestCase
{
    use BuildsAutomationInput;

    public function testEachTriggerServesItsOwnKind(): void
    {
        self::assertSame(AutomationTriggerKind::Time, (new TimeTrigger())->kind());
        self::assertSame(AutomationTriggerKind::TemperatureAbove, (new TemperatureAboveTrigger())->kind());
        self::assertSame(AutomationTriggerKind::TemperatureBelow, (new TemperatureBelowTrigger())->kind());
        self::assertSame(AutomationTriggerKind::Absence, (new AbsenceTrigger())->kind());
        self::assertSame(AutomationTriggerKind::WindowOpen, (new WindowOpenTrigger())->kind());
        self::assertSame(AutomationTriggerKind::WindowClosed, (new WindowClosedTrigger())->kind());
        self::assertSame(AutomationTriggerKind::DeviceUnreachable, (new DeviceUnreachableTrigger())->kind());
        self::assertSame(AutomationTriggerKind::Sunrise, (new SunriseTrigger())->kind());
        self::assertSame(AutomationTriggerKind::Sunset, (new SunsetTrigger())->kind());
    }

    public function testTheTimeTriggerFiresWithinItsWindow(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->setTriggerHour(14);
        $automation->setTriggerMinute(0);

        self::assertTrue((new TimeTrigger())->evaluate($automation, $this->automationInput())->matched);
        // Ein verpasster Lauf ist ein verspäteter Lauf: Der Zeitpunkt gilt einige Minuten.
        self::assertTrue((new TimeTrigger())->evaluate($automation, $this->automationInput(modify: '+4 minutes'))->matched);
    }

    public function testTheTimeTriggerStaysSilentOutsideItsWindow(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->setTriggerHour(14);
        $automation->setTriggerMinute(0);

        self::assertFalse((new TimeTrigger())->evaluate($automation, $this->automationInput(modify: '-1 minute'))->matched);
        self::assertFalse((new TimeTrigger())->evaluate($automation, $this->automationInput(modify: '+10 minutes'))->matched);
    }

    public function testTheTimeTriggerRespectsTheChosenWeekdays(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->setTriggerHour(14);
        $automation->setTriggerMinute(0);
        // Der Prüfzeitpunkt ist ein Montag; hier stehen Samstag und Sonntag.
        $automation->setWeekdays([6, 7]);

        $match = (new TimeTrigger())->evaluate($automation, $this->automationInput());

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.other_weekday', $match->key);
    }

    public function testWithoutATimeTheTimeTriggerSaysSo(): void
    {
        $match = (new TimeTrigger())->evaluate($this->automation(AutomationTriggerKind::Time), $this->automationInput());

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.no_time', $match->key);
    }

    public function testTheWarmerTriggerFiresAboveItsThreshold(): void
    {
        $room = $this->automationRoom();
        $automation = $this->automation(AutomationTriggerKind::TemperatureAbove);
        $automation->setTriggerRoom($room);
        $automation->setTriggerValue(23.0);

        $warm = $this->automationInput(tiles: [7 => $this->automationTile($room, 24.5)]);
        $cool = $this->automationInput(tiles: [7 => $this->automationTile($room, 21.0)]);

        self::assertTrue((new TemperatureAboveTrigger())->evaluate($automation, $warm)->matched);
        self::assertFalse((new TemperatureAboveTrigger())->evaluate($automation, $cool)->matched);
    }

    public function testTheColderTriggerFiresBelowItsThreshold(): void
    {
        $room = $this->automationRoom();
        $automation = $this->automation(AutomationTriggerKind::TemperatureBelow);
        $automation->setTriggerRoom($room);
        $automation->setTriggerValue(18.0);

        $cold = $this->automationInput(tiles: [7 => $this->automationTile($room, 16.0)]);
        $warm = $this->automationInput(tiles: [7 => $this->automationTile($room, 21.0)]);

        self::assertTrue((new TemperatureBelowTrigger())->evaluate($automation, $cold)->matched);
        self::assertFalse((new TemperatureBelowTrigger())->evaluate($automation, $warm)->matched);
    }

    public function testAStaleReadingTriggersNothing(): void
    {
        // Dass es vor drei Stunden kalt war, ist kein Grund, jetzt zu heizen.
        $room = $this->automationRoom();
        $automation = $this->automation(AutomationTriggerKind::TemperatureBelow);
        $automation->setTriggerRoom($room);
        $automation->setTriggerValue(18.0);

        $match = (new TemperatureBelowTrigger())->evaluate(
            $automation,
            $this->automationInput(tiles: [7 => $this->automationTile($room, 16.0, stale: true)]),
        );

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.no_reading', $match->key);
    }

    public function testWithoutARoomTheTemperatureTriggerSaysSo(): void
    {
        $match = (new TemperatureAboveTrigger())->evaluate(
            $this->automation(AutomationTriggerKind::TemperatureAbove),
            $this->automationInput(),
        );

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.no_room', $match->key);
    }

    public function testTheAbsenceTriggerFollowsTheRunningVacation(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);

        self::assertTrue((new AbsenceTrigger())->evaluate($automation, $this->automationInput(absent: true))->matched);
        self::assertFalse((new AbsenceTrigger())->evaluate($automation, $this->automationInput())->matched);
    }

    public function testTheWindowTriggerNeedsAReportingContact(): void
    {
        $room = $this->automationRoom();
        $device = $this->automationDevice($room, capabilities: [Capability::WindowRead]);
        $automation = $this->automation(AutomationTriggerKind::WindowOpen);
        $automation->setTriggerDevice($device);

        $open = $this->automationInput(devices: [3 => $device], windowOpen: [3 => true]);
        $closed = $this->automationInput(devices: [3 => $device], windowOpen: [3 => false]);

        self::assertTrue((new WindowOpenTrigger())->evaluate($automation, $open)->matched);
        self::assertFalse((new WindowOpenTrigger())->evaluate($automation, $closed)->matched);
        self::assertTrue((new WindowClosedTrigger())->evaluate($automation, $closed)->matched);
        self::assertFalse((new WindowClosedTrigger())->evaluate($automation, $open)->matched);
    }

    public function testWithoutAContactNoWindowIsAssumed(): void
    {
        // „Nicht offen" ist nicht „geschlossen": Ein Kontakt, der nichts meldet, meldet
        // nichts.
        $room = $this->automationRoom();
        $device = $this->automationDevice($room, capabilities: [Capability::WindowRead]);
        $automation = $this->automation(AutomationTriggerKind::WindowClosed);
        $automation->setTriggerDevice($device);

        $match = (new WindowClosedTrigger())->evaluate(
            $automation,
            $this->automationInput(devices: [3 => $device], windowOpen: [3 => null]),
        );

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.window_unknown', $match->key);
    }

    public function testADeviceWithoutTheCapabilityTriggersNothing(): void
    {
        $room = $this->automationRoom();
        $device = $this->automationDevice($room);
        $automation = $this->automation(AutomationTriggerKind::WindowOpen);
        $automation->setTriggerDevice($device);

        $match = (new WindowOpenTrigger())->evaluate(
            $automation,
            $this->automationInput(devices: [3 => $device], windowOpen: [3 => true]),
        );

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.no_window_device', $match->key);
    }

    public function testTheUnreachableTriggerCountsTheMinutesSinceTheLastContact(): void
    {
        $silent = $this->automationDevice(contact: $this->automationMoment('-2 hours'));
        $fresh = $this->automationDevice(contact: $this->automationMoment('-5 minutes'));
        $automation = $this->automation(AutomationTriggerKind::DeviceUnreachable);
        $automation->setTriggerDevice($silent);
        $automation->setTriggerValue(60.0);

        self::assertTrue((new DeviceUnreachableTrigger())->evaluate(
            $automation,
            $this->automationInput(devices: [3 => $silent]),
        )->matched);
        self::assertFalse((new DeviceUnreachableTrigger())->evaluate(
            $automation,
            $this->automationInput(devices: [3 => $fresh]),
        )->matched);
    }

    public function testADeviceThatNeverReportedTriggersNothing(): void
    {
        $device = $this->automationDevice();
        $automation = $this->automation(AutomationTriggerKind::DeviceUnreachable);
        $automation->setTriggerDevice($device);
        $automation->setTriggerValue(60.0);

        $match = (new DeviceUnreachableTrigger())->evaluate($automation, $this->automationInput(devices: [3 => $device]));

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.never_seen', $match->key);
    }

    public function testWithoutAThresholdTheUnreachableTriggerSaysSo(): void
    {
        $device = $this->automationDevice(contact: $this->automationMoment('-2 hours'));
        $automation = $this->automation(AutomationTriggerKind::DeviceUnreachable);
        $automation->setTriggerDevice($device);

        $match = (new DeviceUnreachableTrigger())->evaluate($automation, $this->automationInput(devices: [3 => $device]));

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.no_device', $match->key);
    }

    public function testTheSunTriggersFireInTheirWindow(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Sunrise);
        $sunrise = $this->automationMoment();
        $sunset = $this->automationMoment('+4 hours');

        $atSunrise = $this->automationInput(sunrise: $sunrise, sunset: $sunset);

        self::assertTrue((new SunriseTrigger())->evaluate($automation, $atSunrise)->matched);
        self::assertFalse((new SunsetTrigger())->evaluate($automation, $atSunrise)->matched);
    }

    public function testTheSunTriggerShiftsWithItsOffset(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Sunrise);
        // Dreißig Minuten vor dem Aufgang: Der Aufgang liegt eine halbe Stunde nach jetzt.
        $automation->setTriggerValue(-30.0);

        $input = $this->automationInput(sunrise: $this->automationMoment('+30 minutes'));

        self::assertTrue((new SunriseTrigger())->evaluate($automation, $input)->matched);
    }

    public function testWithoutALocationTheSunTriggerSaysSo(): void
    {
        $match = (new SunsetTrigger())->evaluate($this->automation(AutomationTriggerKind::Sunset), $this->automationInput());

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.no_location', $match->key);
    }

    public function testTheSunTriggerRespectsTheChosenWeekdays(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Sunrise);
        $automation->setWeekdays([6, 7]);

        $match = (new SunriseTrigger())->evaluate(
            $automation,
            $this->automationInput(sunrise: $this->automationMoment()),
        );

        self::assertFalse($match->matched);
        self::assertSame('automation.observed.other_weekday', $match->key);
    }
}
