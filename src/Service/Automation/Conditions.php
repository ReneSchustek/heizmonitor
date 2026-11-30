<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\Automation;
use App\Entity\AutomationCondition;
use App\Enum\AutomationConditionKind;
use App\ValueObject\AutomationInput;

/**
 * Prüft die zusätzlichen Einschränkungen einer Automation.
 *
 * Alle müssen zutreffen. Ohne Bedingung löst der Auslöser allein aus — das ist der
 * Normalfall und deshalb der ohne Eintrag.
 *
 * Eine Bedingung, die sich nicht prüfen lässt, trifft nicht zu. Ohne Außentemperatur
 * gibt es keine Aussage darüber, ob es draußen kälter als fünf Grad ist; sie zu unterstellen
 * hieße, aufgrund einer Annahme in eine Wohnung zu greifen.
 *
 * Ohne Datenbank prüfbar. Sie bekommt ihre Eingaben als Wertobjekt.
 */
final readonly class Conditions
{
    /**
     * Die erste Bedingung, die nicht zutrifft — oder `null`, wenn alle zutreffen.
     *
     * Die erste und nicht alle: Der Lauf hört an der ersten auf, und wer den Grund liest,
     * will einen und keine Liste.
     */
    public function firstUnmet(Automation $automation, AutomationInput $input): ?string
    {
        foreach ($automation->getConditions() as $condition) {
            if (!$this->holds($condition, $input)) {
                return $condition->getKind()->label();
            }
        }

        return null;
    }

    private function holds(AutomationCondition $condition, AutomationInput $input): bool
    {
        return match ($condition->getKind()) {
            AutomationConditionKind::TimeWindow => $this->withinHours($condition, $input),
            AutomationConditionKind::Weekday => $this->onWeekday($condition, $input),
            AutomationConditionKind::OutsideBelow => $this->outsideBelow($condition, $input),
            AutomationConditionKind::RoomAbove => $this->room($condition, $input, true),
            AutomationConditionKind::RoomBelow => $this->room($condition, $input, false),
        };
    }

    /**
     * Ein Uhrzeitfenster, das über Mitternacht laufen darf.
     */
    private function withinHours(AutomationCondition $condition, AutomationInput $input): bool
    {
        $from = $condition->getFromHour();
        $until = $condition->getUntilHour();

        if (null === $from || null === $until) {
            return false;
        }

        $hour = (int) $input->moment->format('G');

        return $from <= $until
            ? $hour >= $from && $hour < $until
            : $hour >= $from || $hour < $until;
    }

    private function onWeekday(AutomationCondition $condition, AutomationInput $input): bool
    {
        $days = $condition->getWeekdays();

        return [] !== $days && \in_array($input->weekday(), $days, true);
    }

    private function outsideBelow(AutomationCondition $condition, AutomationInput $input): bool
    {
        $limit = $condition->getValue();

        return null !== $limit && null !== $input->outside && $input->outside < $limit;
    }

    private function room(AutomationCondition $condition, AutomationInput $input, bool $above): bool
    {
        $limit = $condition->getValue();
        $measured = $input->temperatureOf($condition->getRoom());

        if (null === $limit || null === $measured) {
            return false;
        }

        return $above ? $measured > $limit : $measured < $limit;
    }
}
