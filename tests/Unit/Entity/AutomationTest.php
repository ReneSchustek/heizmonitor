<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Automation;
use App\Entity\AutomationAction;
use App\Entity\AutomationCondition;
use App\Entity\AutomationRun;
use App\Enum\AutomationActionKind;
use App\Enum\AutomationConditionKind;
use App\Enum\AutomationOutcome;
use App\Enum\AutomationTriggerKind;
use App\Enum\Weekday;
use App\Tests\Support\BuildsAutomationInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Automation, ihre Bedingungen, Aktionen und ihr Protokoll.
 *
 * Die Reihenfolge der Aktionen trägt eine Aussage. „Erst das Profil, dann das Bad zwei
 * Grad wärmer" ergibt etwas anderes als umgekehrt.
 *
 * Die Höchstzahl schaltet ab, statt zu drosseln. Eine gedrosselte Automation schaltet
 * morgen weiter hin und her; eine abgeschaltete fällt auf.
 */
#[CoversClass(Automation::class)]
#[CoversClass(AutomationAction::class)]
#[CoversClass(AutomationCondition::class)]
#[CoversClass(AutomationRun::class)]
#[CoversClass(AutomationOutcome::class)]
#[CoversClass(AutomationTriggerKind::class)]
#[CoversClass(AutomationActionKind::class)]
#[CoversClass(AutomationConditionKind::class)]
#[CoversClass(Weekday::class)]
final class AutomationTest extends TestCase
{
    use BuildsAutomationInput;

    public function testTheDescribingFieldsComeBackAsTheyWentIn(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->setName('Nachtabsenkung');
        $automation->setNote('Weil das Bad morgens kalt ist.');
        $automation->setTrigger(AutomationTriggerKind::Sunset);
        $automation->setTriggerValue(-15.0);
        $automation->setOverridesAbsence(true);

        self::assertSame('Nachtabsenkung', $automation->getName());
        self::assertSame('Weil das Bad morgens kalt ist.', $automation->getNote());
        self::assertSame(AutomationTriggerKind::Sunset, $automation->getTrigger());
        self::assertSame(-15.0, $automation->getTriggerValue());
        self::assertTrue($automation->overridesAbsence());
        self::assertTrue($automation->isActive());
        self::assertSame('Haus', $automation->getProperty()->getName());
    }

    public function testHoursAndMinutesStayWithinTheDay(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->setTriggerHour(30);
        $automation->setTriggerMinute(90);

        self::assertSame(23, $automation->getTriggerHour());
        self::assertSame(59, $automation->getTriggerMinute());

        $automation->setTriggerHour(null);
        $automation->setTriggerMinute(null);

        self::assertNull($automation->getTriggerHour());
        self::assertNull($automation->getTriggerMinute());
    }

    public function testWeekdaysAreSortedAndCleaned(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->setWeekdays([7, 1, 1, 9, 0, 3]);

        self::assertSame([1, 3, 7], $automation->getWeekdays());
        self::assertTrue($automation->coversWeekday(3));
        self::assertFalse($automation->coversWeekday(2));
    }

    public function testWithoutWeekdaysEveryDayIsMeant(): void
    {
        self::assertTrue($this->automation(AutomationTriggerKind::Time)->coversWeekday(4));
    }

    public function testTheDailyLimitIsAtLeastOne(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->setDailyLimit(0);

        self::assertSame(1, $automation->getDailyLimit());
    }

    public function testConditionsAndActionsKeepTheirOrder(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $first = $this->automationAction(AutomationActionKind::ApplyProfile);
        $second = $this->automationAction(AutomationActionKind::SetTarget);

        $automation->addAction($first);
        $automation->addAction($second);
        $automation->addAction($first);

        self::assertCount(2, $automation->getActions());
        self::assertSame(0, $first->getPosition());
        self::assertSame(1, $second->getPosition());
        self::assertSame([$first, $second], $automation->orderedActions());
        self::assertSame($automation, $first->getAutomation());

        $automation->removeAction($first);
        self::assertCount(1, $automation->getActions());
    }

    public function testAnAddedActionStaysBehindTheRestAfterARemoval(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $first = $this->automationAction(AutomationActionKind::ApplyProfile);
        $second = $this->automationAction(AutomationActionKind::SetTarget);
        $automation->addAction($first);
        $automation->addAction($second);
        $automation->removeAction($first);

        $third = $this->automationAction(AutomationActionKind::Notify);
        $automation->addAction($third);

        self::assertGreaterThan($second->getPosition(), $third->getPosition());
    }

    public function testAChangedTriggerIsEvaluatedAnew(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->holdTrigger();
        $automation->setTrigger(AutomationTriggerKind::Sunset);

        self::assertFalse($automation->isTriggerHeld());

        $automation->holdTrigger();
        $automation->setWeekdays([1]);

        self::assertFalse($automation->isTriggerHeld());
    }

    public function testAConditionCarriesItsOwnFields(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $condition = $this->automationCondition(AutomationConditionKind::TimeWindow);
        $condition->setRoom($this->automationRoom());
        $condition->setValue(21.5);
        $condition->setFromHour(30);
        $condition->setUntilHour(-5);
        $condition->setWeekdays([3, 3, 8]);
        $automation->addCondition($condition);

        self::assertSame(AutomationConditionKind::TimeWindow, $condition->getKind());
        self::assertSame('Bad', $condition->getRoom()?->getName());
        self::assertSame(21.5, $condition->getValue());
        self::assertSame(23, $condition->getFromHour());
        self::assertSame(0, $condition->getUntilHour());
        self::assertSame([3], $condition->getWeekdays());
        self::assertSame(0, $condition->getPosition());
        self::assertSame($automation, $condition->getAutomation());
        self::assertNull($condition->getId());

        $automation->removeCondition($condition);
        self::assertCount(0, $automation->getConditions());
    }

    public function testAnActionCarriesItsOwnFields(): void
    {
        $action = $this->automationAction(AutomationActionKind::SetTarget);
        $action->setValue(19.5);

        self::assertSame(AutomationActionKind::SetTarget, $action->getKind());
        self::assertSame(19.5, $action->getValue());
        self::assertNull($action->getRoom());
        self::assertNull($action->getGroup());
        self::assertNull($action->getProfile());
        self::assertNull($action->getChannel());
        self::assertNull($action->getId());
        self::assertNull($action->getAutomation());
    }

    public function testTheLimitSwitchesTheAutomationOff(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $automation->stopAtLimit($this->automationMoment());

        self::assertFalse($automation->isActive());
        self::assertSame(AutomationOutcome::LimitReached, $automation->getLastOutcome());
        self::assertEquals($this->automationMoment(), $automation->getLastRunAt());
    }

    public function testARunKeepsItsObservationAndItsOutcome(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Time);
        $run = new AutomationRun(
            $automation,
            $this->automationMoment(),
            AutomationOutcome::Executed,
            'automation.observed.time_reached',
            ['%time%' => '06:00'],
        );
        $run->setActions(-3);
        $run->setBlockedBy('automation.condition.weekday');

        self::assertSame($automation, $run->getAutomation());
        self::assertSame('automation.observed.time_reached', $run->getObservationKey());
        self::assertSame(['%time%' => '06:00'], $run->getObservation());
        self::assertSame(0, $run->getActions());
        self::assertSame('automation.condition.weekday', $run->getBlockedBy());
        self::assertEquals($this->automationMoment(), $run->getRanAt());
        self::assertNull($run->getGroup());
        self::assertNull($run->getId());
    }

    public function testEveryEnumNamesItsLabel(): void
    {
        foreach (AutomationTriggerKind::cases() as $kind) {
            self::assertSame('automation.trigger.'.$kind->value, $kind->label());
            self::assertSame('automation.trigger_help.'.$kind->value, $kind->help());
        }

        foreach (AutomationActionKind::cases() as $kind) {
            self::assertSame('automation.action.'.$kind->value, $kind->label());
            self::assertSame('automation.action_help.'.$kind->value, $kind->help());
        }

        foreach (AutomationConditionKind::cases() as $kind) {
            self::assertSame('automation.condition.'.$kind->value, $kind->label());
        }

        foreach (AutomationOutcome::cases() as $outcome) {
            self::assertSame('automation.outcome.'.$outcome->value, $outcome->label());
            self::assertNotSame('', $outcome->tone());
        }

        foreach (Weekday::cases() as $day) {
            self::assertSame('weekday.'.$day->value, $day->label());
        }
    }

    public function testTheEnumsSayWhatTheyNeed(): void
    {
        self::assertTrue(AutomationTriggerKind::TemperatureAbove->needsRoom());
        self::assertTrue(AutomationTriggerKind::WindowOpen->needsDevice());
        self::assertTrue(AutomationTriggerKind::Time->needsTime());
        self::assertTrue(AutomationTriggerKind::Sunrise->needsLocation());
        self::assertFalse(AutomationTriggerKind::Absence->needsValue());
        self::assertNull(AutomationTriggerKind::Absence->requires());

        self::assertTrue(AutomationActionKind::SetTarget->needsRoom());
        self::assertTrue(AutomationActionKind::ApplyProfile->needsProfile());
        self::assertTrue(AutomationActionKind::SwitchGroup->needsGroup());
        self::assertFalse(AutomationActionKind::Notify->changesHeating());
        self::assertTrue(AutomationActionKind::SetTarget->changesHeating());

        self::assertTrue(AutomationConditionKind::RoomBelow->needsRoom());
        self::assertFalse(AutomationConditionKind::Weekday->needsRoom());

        self::assertTrue(Weekday::Sunday->isWeekend());
        self::assertFalse(Weekday::Monday->isWeekend());
    }

    public function testWeekdaysConvertBothWays(): void
    {
        self::assertSame([Weekday::Monday, Weekday::Sunday], Weekday::of([1, 9, 7]));
        self::assertSame([1, 7], Weekday::numbers([Weekday::Monday, Weekday::Sunday]));
        // Was keine Aufzählung ist, ergibt keine Zahlen — ein Formular liefert manchmal null.
        self::assertSame([], Weekday::numbers(null));
        self::assertSame([], Weekday::numbers(['Montag']));
    }
}
