<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * An welchen Tagen ein Umschaltpunkt gilt.
 *
 * Muster statt sieben Zeilen: „Mo–Fr um 6 Uhr auf 21 Grad" ist ein Umschaltpunkt und
 * nicht fünf. Wer fünf daraus macht, muss sie später fünfmal ändern — und ändert vier.
 */
enum DayPattern: string
{
    case Monday = 'monday';
    case Tuesday = 'tuesday';
    case Wednesday = 'wednesday';
    case Thursday = 'thursday';
    case Friday = 'friday';
    case Saturday = 'saturday';
    case Sunday = 'sunday';
    case WorkDays = 'workdays';
    case Weekend = 'weekend';
    case Daily = 'daily';

    public function label(): string
    {
        return 'schedule.day.'.$this->value;
    }

    /**
     * Ob das Muster diesen Wochentag einschließt — 1 ist Montag, 7 ist Sonntag.
     */
    public function matches(int $weekday): bool
    {
        return match ($this) {
            self::Monday => 1 === $weekday,
            self::Tuesday => 2 === $weekday,
            self::Wednesday => 3 === $weekday,
            self::Thursday => 4 === $weekday,
            self::Friday => 5 === $weekday,
            self::Saturday => 6 === $weekday,
            self::Sunday => 7 === $weekday,
            self::WorkDays => $weekday <= 5,
            self::Weekend => $weekday >= 6,
            self::Daily => true,
        };
    }
}
