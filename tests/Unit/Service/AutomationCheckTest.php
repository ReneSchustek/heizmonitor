<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Automation;
use App\Entity\AutomationAction;
use App\Enum\AutomationActionKind;
use App\Enum\AutomationTriggerKind;
use App\Enum\Capability;
use App\Service\AutomationCheck;
use App\Tests\Support\BuildsAutomationInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Eine Automation, die nie auslösen kann, entsteht gar nicht erst.
 *
 * Ein Fensterauslöser ohne Fensterkontakt bliebe stumm, und der Betreiber suchte den
 * Fehler an der falschen Stelle.
 *
 * Ohne Aktion tut eine Automation nichts. Eine Regel, die nichts tut, ist keine Regel,
 * sondern eine Notiz.
 */
#[CoversClass(AutomationCheck::class)]
final class AutomationCheckTest extends TestCase
{
    use BuildsAutomationInput;

    public function testACompleteAutomationPasses(): void
    {
        $automation = $this->automation(AutomationTriggerKind::TemperatureBelow);
        $automation->setTriggerRoom($this->automationRoom());
        $automation->setTriggerValue(18.0);

        $action = $this->automationAction(AutomationActionKind::SetTarget);
        $action->setRoom($this->automationRoom());
        $action->setValue(22.0);
        $automation->addAction($action);

        self::assertNull((new AutomationCheck())->refusalFor($automation));
    }

    public function testAWindowTriggerNeedsADeviceThatReportsWindows(): void
    {
        $automation = $this->automation(AutomationTriggerKind::WindowOpen);
        $automation->setTriggerDevice($this->automationDevice($this->automationRoom()));
        $automation->addAction($this->completeAction());

        self::assertSame('automation.refused.trigger_capability', (new AutomationCheck())->refusalFor($automation));
    }

    public function testAWindowTriggerWithACapableDevicePasses(): void
    {
        $automation = $this->automation(AutomationTriggerKind::WindowOpen);
        $automation->setTriggerDevice($this->automationDevice(
            $this->automationRoom(),
            capabilities: [Capability::WindowRead],
        ));
        $automation->addAction($this->completeAction());

        self::assertNull((new AutomationCheck())->refusalFor($automation));
    }

    public function testAWindowTriggerWithoutADeviceIsRefused(): void
    {
        $automation = $this->automation(AutomationTriggerKind::WindowOpen);
        $automation->addAction($this->completeAction());

        self::assertSame('automation.refused.trigger_device', (new AutomationCheck())->refusalFor($automation));
    }

    public function testATemperatureTriggerNeedsARoom(): void
    {
        $automation = $this->automation(AutomationTriggerKind::TemperatureAbove);
        $automation->setTriggerValue(23.0);
        $automation->addAction($this->completeAction());

        self::assertSame('automation.refused.trigger_room', (new AutomationCheck())->refusalFor($automation));
    }

    public function testATemperatureTriggerNeedsAValue(): void
    {
        $automation = $this->automation(AutomationTriggerKind::TemperatureAbove);
        $automation->setTriggerRoom($this->automationRoom());
        $automation->addAction($this->completeAction());

        self::assertSame('automation.refused.trigger_value', (new AutomationCheck())->refusalFor($automation));
    }

    public function testATimeTriggerNeedsATime(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->addAction($this->completeAction());

        self::assertSame('automation.refused.trigger_time', (new AutomationCheck())->refusalFor($automation));
    }

    public function testASunTriggerNeedsTheLocationOfTheProperty(): void
    {
        $automation = new Automation(
            $this->automationProperty(located: false),
            'Probe',
            AutomationTriggerKind::Sunrise,
        );
        $automation->addAction($this->completeAction());

        self::assertSame('automation.refused.trigger_location', (new AutomationCheck())->refusalFor($automation));
    }

    public function testAnAutomationWithoutAnActionIsRefused(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);

        self::assertSame('automation.refused.no_action', (new AutomationCheck())->refusalFor($automation));
    }

    public function testEachActionKindNamesWhatItLacks(): void
    {
        self::assertSame('automation.refused.action_value', $this->refusalForAction(AutomationActionKind::SetTarget));
        self::assertSame('automation.refused.action_profile', $this->refusalForAction(AutomationActionKind::ApplyProfile));
        self::assertSame('automation.refused.action_group', $this->refusalForAction(AutomationActionKind::SwitchGroup));
        self::assertSame('automation.refused.action_channel', $this->refusalForAction(AutomationActionKind::Notify));
    }

    public function testASetTargetActionNeedsARoom(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $action = $this->automationAction(AutomationActionKind::SetTarget);
        $action->setValue(22.0);
        $automation->addAction($action);

        self::assertSame('automation.refused.action_room', (new AutomationCheck())->refusalFor($automation));
    }

    private function refusalForAction(AutomationActionKind $kind): ?string
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $automation->addAction($this->automationAction($kind));

        return (new AutomationCheck())->refusalFor($automation);
    }

    /**
     * Eine Aktion, an der nichts fehlt — damit die Prüfung am Auslöser scheitert.
     */
    private function completeAction(): AutomationAction
    {
        $action = $this->automationAction(AutomationActionKind::SetTarget);
        $action->setRoom($this->automationRoom());
        $action->setValue(22.0);

        return $action;
    }
}
