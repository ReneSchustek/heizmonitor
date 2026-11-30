<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Automation;

use App\Entity\NotificationChannel;
use App\Enum\AutomationActionKind;
use App\Enum\NotificationChannelKind;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\Automation\ApplyProfileAction;
use App\Service\Automation\NotifyAction;
use App\Service\Automation\SetTargetAction;
use App\Tests\Support\BuildsAutomationInput;
use App\ValueObject\ActionPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Aktionen ohne Steuerungskette — ihre unvollständigen Fälle.
 *
 * Eine Aktion, der eine Angabe fehlt, tut nichts und sagt das. Sie stillschweigend zu
 * übergehen ergäbe eine Automation, die scheinbar läuft und nichts bewirkt.
 *
 * Die vollständigen Fälle stehen in der Prüfstrecke des Laufs: Sie brauchen Geräte, und
 * Geräte brauchen eine Datenbank. Dort stehen auch die beiden Aktionen, die über die
 * Steuerungskette rechnen — sie ist endgültig und lässt sich nicht nachbilden.
 */
#[CoversClass(SetTargetAction::class)]
#[CoversClass(ApplyProfileAction::class)]
#[CoversClass(NotifyAction::class)]
#[CoversClass(ActionPlan::class)]
final class AutomationActionsTest extends TestCase
{
    use BuildsAutomationInput;

    public function testEachActionServesItsOwnKind(): void
    {
        self::assertSame(AutomationActionKind::SetTarget, $this->setTarget()->kind());
        self::assertSame(AutomationActionKind::ApplyProfile, $this->applyProfile()->kind());
        self::assertSame(AutomationActionKind::Notify, (new NotifyAction())->kind());
    }

    public function testASetTargetActionWithoutARoomRefuses(): void
    {
        $action = $this->automationAction(AutomationActionKind::SetTarget);
        $action->setValue(22.0);

        $plan = $this->setTarget()->plan($action, $this->automationInput());

        self::assertSame('automation.refused.incomplete', $plan->refusal);
        self::assertTrue($plan->isEmpty());
    }

    public function testAProfileActionWithoutAProfileRefuses(): void
    {
        $plan = $this->applyProfile()->plan(
            $this->automationAction(AutomationActionKind::ApplyProfile),
            $this->automationInput(),
        );

        self::assertSame('automation.refused.incomplete', $plan->refusal);
    }

    public function testANotifyActionWithoutAChannelRefuses(): void
    {
        $plan = (new NotifyAction())->plan(
            $this->automationAction(AutomationActionKind::Notify),
            $this->automationInput(),
        );

        self::assertSame('automation.refused.no_channel', $plan->refusal);
        self::assertNull($plan->channel);
    }

    public function testASwitchedOffChannelIsPassedOver(): void
    {
        // Einen Weg abzuschalten ist eine Entscheidung, keine Störung.
        $channel = new NotificationChannel(
            $this->automationProperty(),
            'Postfach',
            NotificationChannelKind::Mail,
        );
        $channel->setActive(false);

        $action = $this->automationAction(AutomationActionKind::Notify);
        $action->setChannel($channel);

        self::assertSame('automation.refused.no_channel', (new NotifyAction())->plan($action, $this->automationInput())->refusal);
    }

    public function testAnActiveChannelBecomesThePlan(): void
    {
        $channel = new NotificationChannel(
            $this->automationProperty(),
            'Postfach',
            NotificationChannelKind::Mail,
        );

        $action = $this->automationAction(AutomationActionKind::Notify);
        $action->setChannel($channel);

        $plan = (new NotifyAction())->plan($action, $this->automationInput());

        self::assertNull($plan->refusal);
        self::assertSame($channel, $plan->channel);
        self::assertFalse($plan->isEmpty());
    }

    private function setTarget(): SetTargetAction
    {
        return new SetTargetAction($this->createStub(SmartHomeDeviceRepository::class));
    }

    private function applyProfile(): ApplyProfileAction
    {
        return new ApplyProfileAction($this->createStub(SmartHomeDeviceRepository::class));
    }
}
