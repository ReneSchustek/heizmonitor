<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Eine zusätzliche Einschränkung neben dem Auslöser.
 *
 * Alle müssen zutreffen. Ohne Bedingung löst der Auslöser allein aus; das ist der
 * Normalfall und deshalb der ohne Eintrag.
 */
enum AutomationConditionKind: string
{
    /** Nur zwischen zwei Uhrzeiten. */
    case TimeWindow = 'time_window';

    /** Nur an bestimmten Wochentagen. */
    case Weekday = 'weekday';

    /** Nur, wenn es draußen kälter ist als ein Wert. */
    case OutsideBelow = 'outside_below';

    /** Nur, wenn ein Raum wärmer oder kälter ist als ein Wert. */
    case RoomAbove = 'room_above';
    case RoomBelow = 'room_below';

    public function label(): string
    {
        return 'automation.condition.'.$this->value;
    }

    public function needsRoom(): bool
    {
        return self::RoomAbove === $this || self::RoomBelow === $this;
    }
}
