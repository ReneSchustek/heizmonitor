<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\NotificationChannel;
use App\Entity\NotificationRule;
use App\Entity\Property;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Enum\NotificationChannelKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Wofür eine Regel zuständig ist und wann sie schweigt.
 *
 * Die Ruhezeit läuft oft über Mitternacht. Von 22 bis 7 Uhr ist der Normalfall; eine
 * Prüfung, die nur von 1 bis 5 Uhr denkt, ließe genau den häufigeren Fall nie in Kraft
 * treten.
 *
 * Der Mindestgrad lässt Schwereres durch, nicht Leichteres. Wer ab „auffällig" gemeldet
 * bekommt, will auch „widersprüchlich" hören.
 */
#[CoversClass(NotificationRule::class)]
final class NotificationRuleTest extends TestCase
{
    public function testARuleCoversItsOwnKindAndEverythingHeavier(): void
    {
        $rule = $this->rule();
        $rule->setMinimumSeverity(FindingSeverity::Remarkable);

        self::assertTrue($rule->covers(AnomalyKind::BatteryLow, FindingSeverity::Critical));
        self::assertTrue($rule->covers(AnomalyKind::BatteryLow, FindingSeverity::Remarkable));
        self::assertFalse($rule->covers(AnomalyKind::BatteryLow, FindingSeverity::Notice));
        self::assertFalse($rule->covers(AnomalyKind::BatteryLow, FindingSeverity::Info));
    }

    public function testARuleForOneKindIgnoresTheOthers(): void
    {
        $rule = $this->rule();
        $rule->setKind(AnomalyKind::DeviceUnreachable);

        self::assertTrue($rule->covers(AnomalyKind::DeviceUnreachable, FindingSeverity::Critical));
        self::assertFalse($rule->covers(AnomalyKind::BatteryLow, FindingSeverity::Critical));
    }

    public function testADisabledRuleCoversNothing(): void
    {
        $rule = $this->rule();
        $rule->setActive(false);

        self::assertFalse($rule->covers(AnomalyKind::BatteryLow, FindingSeverity::Critical));
    }

    public function testWithoutQuietHoursNoHourIsQuiet(): void
    {
        $rule = $this->rule();

        self::assertFalse($rule->hasQuietHours());
        self::assertFalse($rule->isQuietAt(3));
    }

    public function testHalfAQuietPeriodIsNoQuietPeriod(): void
    {
        // Eine Ruhezeit braucht Anfang und Ende. Eine halbe wäre eine, deren Ende jemand
        // vergessen hat — und dann schwiege die Anwendung für immer.
        $rule = $this->rule();
        $rule->setQuietFromHour(22);

        self::assertFalse($rule->hasQuietHours());
        self::assertFalse($rule->isQuietAt(23));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function nightHours(): iterable
    {
        yield 'kurz vor der Ruhezeit' => [21, false];
        yield 'Beginn der Ruhezeit' => [22, true];
        yield 'nach Mitternacht' => [2, true];
        yield 'letzte Stunde der Ruhezeit' => [6, true];
        yield 'Ende der Ruhezeit' => [7, false];
        yield 'mitten am Tag' => [14, false];
    }

    #[DataProvider('nightHours')]
    public function testAQuietPeriodRunsAcrossMidnight(int $hour, bool $quiet): void
    {
        $rule = $this->rule();
        $rule->setQuietFromHour(22);
        $rule->setQuietUntilHour(7);

        self::assertSame($quiet, $rule->isQuietAt($hour));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function dayHours(): iterable
    {
        yield 'davor' => [0, false];
        yield 'Beginn' => [1, true];
        yield 'mittendrin' => [3, true];
        yield 'Ende' => [5, false];
    }

    #[DataProvider('dayHours')]
    public function testAQuietPeriodWithinOneDayWorksToo(int $hour, bool $quiet): void
    {
        $rule = $this->rule();
        $rule->setQuietFromHour(1);
        $rule->setQuietUntilHour(5);

        self::assertSame($quiet, $rule->isQuietAt($hour));
    }

    public function testAChannelIsAddedOnceAndCanBeTakenOut(): void
    {
        $rule = $this->rule();
        $channel = $this->channel($rule->getProperty());

        $rule->addChannel($channel);
        $rule->addChannel($channel);

        self::assertCount(1, $rule->getChannels());

        $rule->removeChannel($channel);

        self::assertCount(0, $rule->getChannels());
    }

    public function testNegativeWaitingTimesAreNoWaitingTimes(): void
    {
        $rule = $this->rule();
        $rule->setDigestMinutes(-5);
        $rule->setCooldownMinutes(-1);
        $rule->setDailyDigestHour(30);

        self::assertSame(0, $rule->getDigestMinutes());
        self::assertSame(0, $rule->getCooldownMinutes());
        self::assertSame(23, $rule->getDailyDigestHour());
    }

    public function testTheDescribingFieldsComeBackAsTheyWentIn(): void
    {
        $rule = $this->rule();
        $rule->setName('Nur Kritisches');
        $rule->setNote('Weil das Bad im Winter einfriert.');
        $rule->setDailyDigest(true);

        self::assertSame('Nur Kritisches', $rule->getName());
        self::assertSame('Weil das Bad im Winter einfriert.', $rule->getNote());
        self::assertTrue($rule->isDailyDigest());
        self::assertNull($rule->getKind());
        self::assertNull($rule->getId());
        self::assertSame('Haus', $rule->getProperty()->getName());
    }

    private function rule(): NotificationRule
    {
        return new NotificationRule($this->property(), 'Alles Auffällige');
    }

    private function channel(Property $property): NotificationChannel
    {
        return new NotificationChannel($property, 'Postfach', NotificationChannelKind::Mail);
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01 00:00:00'));
    }
}
