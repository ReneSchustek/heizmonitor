<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Automation;

use App\Enum\AutomationConditionKind;
use App\Enum\AutomationTriggerKind;
use App\Service\Automation\Conditions;
use App\Tests\Support\BuildsAutomationInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die zusätzlichen Einschränkungen.
 *
 * Alle müssen zutreffen. Ohne Bedingung löst der Auslöser allein aus.
 *
 * Eine Bedingung, die sich nicht prüfen lässt, trifft nicht zu. Ohne Außentemperatur
 * gibt es keine Aussage darüber, ob es draußen kälter als fünf Grad ist; sie zu unterstellen
 * hieße, aufgrund einer Annahme in eine Wohnung zu greifen.
 */
#[CoversClass(Conditions::class)]
final class ConditionsTest extends TestCase
{
    use BuildsAutomationInput;

    public function testWithoutConditionsNothingStandsInTheWay(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);

        self::assertNull((new Conditions())->firstUnmet($automation, $this->automationInput()));
    }

    public function testATimeWindowHoldsOnlyWithinItsHours(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $condition = $this->automationCondition(AutomationConditionKind::TimeWindow);
        $condition->setFromHour(12);
        $condition->setUntilHour(18);
        $automation->addCondition($condition);

        // Der Prüfzeitpunkt ist 14 Uhr.
        self::assertNull((new Conditions())->firstUnmet($automation, $this->automationInput()));
        self::assertNotNull((new Conditions())->firstUnmet($automation, $this->automationInput(modify: '+6 hours')));
    }

    public function testATimeWindowMayRunAcrossMidnight(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $condition = $this->automationCondition(AutomationConditionKind::TimeWindow);
        $condition->setFromHour(22);
        $condition->setUntilHour(7);
        $automation->addCondition($condition);

        self::assertNotNull((new Conditions())->firstUnmet($automation, $this->automationInput()));
        self::assertNull((new Conditions())->firstUnmet($automation, $this->automationInput(modify: '+9 hours')));
    }

    public function testAHalfTimeWindowHoldsNever(): void
    {
        // Eine Bedingung, deren Ende jemand vergessen hat, ist keine Bedingung.
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $condition = $this->automationCondition(AutomationConditionKind::TimeWindow);
        $condition->setFromHour(12);
        $automation->addCondition($condition);

        self::assertNotNull((new Conditions())->firstUnmet($automation, $this->automationInput()));
    }

    public function testAWeekdayConditionHoldsOnItsDays(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $condition = $this->automationCondition(AutomationConditionKind::Weekday);
        // Der Prüfzeitpunkt ist ein Montag.
        $condition->setWeekdays([1, 2, 3]);
        $automation->addCondition($condition);

        self::assertNull((new Conditions())->firstUnmet($automation, $this->automationInput()));
        self::assertNotNull((new Conditions())->firstUnmet($automation, $this->automationInput(modify: '+5 days')));
    }

    public function testAnEmptyWeekdayConditionHoldsNever(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $automation->addCondition($this->automationCondition(AutomationConditionKind::Weekday));

        self::assertNotNull((new Conditions())->firstUnmet($automation, $this->automationInput()));
    }

    public function testTheOutsideConditionNeedsAMeasuredTemperature(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $condition = $this->automationCondition(AutomationConditionKind::OutsideBelow);
        $condition->setValue(5.0);
        $automation->addCondition($condition);

        self::assertNull((new Conditions())->firstUnmet($automation, $this->automationInput(outside: 2.0)));
        self::assertNotNull((new Conditions())->firstUnmet($automation, $this->automationInput(outside: 12.0)));
        // Ohne Wetterreihe gibt es keine Aussage — und damit keine erfüllte Bedingung.
        self::assertNotNull((new Conditions())->firstUnmet($automation, $this->automationInput()));
    }

    public function testTheRoomConditionsCompareInBothDirections(): void
    {
        $room = $this->automationRoom();
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $above = $this->automationCondition(AutomationConditionKind::RoomAbove);
        $above->setRoom($room);
        $above->setValue(20.0);
        $automation->addCondition($above);

        self::assertNull((new Conditions())->firstUnmet(
            $automation,
            $this->automationInput(tiles: [7 => $this->automationTile($room, 22.0)]),
        ));
        self::assertNotNull((new Conditions())->firstUnmet(
            $automation,
            $this->automationInput(tiles: [7 => $this->automationTile($room, 18.0)]),
        ));

        $colder = $this->automation(AutomationTriggerKind::Absence);
        $below = $this->automationCondition(AutomationConditionKind::RoomBelow);
        $below->setRoom($room);
        $below->setValue(20.0);
        $colder->addCondition($below);

        self::assertNull((new Conditions())->firstUnmet(
            $colder,
            $this->automationInput(tiles: [7 => $this->automationTile($room, 18.0)]),
        ));
    }

    public function testARoomConditionWithoutAValueHoldsNever(): void
    {
        // Ohne Grenzwert gibt es keinen Vergleich — und ohne Vergleich keine erfüllte
        // Bedingung.
        $room = $this->automationRoom();
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $condition = $this->automationCondition(AutomationConditionKind::RoomAbove);
        $condition->setRoom($room);
        $automation->addCondition($condition);

        self::assertNotNull((new Conditions())->firstUnmet(
            $automation,
            $this->automationInput(tiles: [7 => $this->automationTile($room, 22.0)]),
        ));
    }

    public function testTheFirstUnmetConditionIsNamed(): void
    {
        // Die erste und nicht alle: Wer den Grund liest, will einen und keine Liste.
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $automation->addCondition($this->automationCondition(AutomationConditionKind::Weekday));

        $outside = $this->automationCondition(AutomationConditionKind::OutsideBelow);
        $outside->setValue(5.0);
        $automation->addCondition($outside);

        self::assertSame(
            AutomationConditionKind::Weekday->label(),
            (new Conditions())->firstUnmet($automation, $this->automationInput()),
        );
    }
}
