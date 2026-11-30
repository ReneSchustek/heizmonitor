<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\LocalMidnight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Der Beginn eines Tages in der Zeitzone eines Objekts.
 *
 * Ein Tag aus der Datenbank hat keine Zeitzone. Wer ihn mit einem Zeitpunkt in der
 * Zeitzone des Objekts vergleicht, bekommt eine Periode mit 21 statt 20 Tagen — der Versatz
 * allein reicht für einen weiteren angefangenen Tag.
 */
#[CoversClass(LocalMidnight::class)]
final class LocalMidnightTest extends TestCase
{
    public function testTheDayBeginsAtMidnightWhereTheBuildingStands(): void
    {
        $day = new \DateTimeImmutable('2026-09-24 00:00:00', new \DateTimeZone('UTC'));

        $midnight = LocalMidnight::of($day, 'Europe/Berlin');

        self::assertSame('2026-09-24 00:00:00', $midnight->format('Y-m-d H:i:s'));
        self::assertSame('Europe/Berlin', $midnight->getTimezone()->getName());
        // In Berliner Sommerzeit ist das zwei Stunden vor Mitternacht UTC.
        self::assertSame('2026-09-23 22:00:00', $midnight->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
    }

    public function testTheTimeOfDayOfTheInputIsDropped(): void
    {
        // Ohne die ausdrücklich genannte Uhrzeit übernähme die Umwandlung die aktuelle
        // Stunde, und der Tag begänne mittags.
        $day = new \DateTimeImmutable('2026-09-24 17:43:12', new \DateTimeZone('UTC'));

        self::assertSame('00:00:00', LocalMidnight::of($day, 'Europe/Berlin')->format('H:i:s'));
    }

    public function testAnUnknownTimezoneIsAProgrammingError(): void
    {
        $this->expectException(\Exception::class);

        LocalMidnight::of(new \DateTimeImmutable('2026-09-24'), 'Mitten/Im/Nirgendwo');
    }
}
