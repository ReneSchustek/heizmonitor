<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Property;
use App\Enum\OverrideEnding;
use App\Repository\SettingRepository;
use App\Service\OverridePeriod;
use App\Service\SettingCatalog;
use App\Service\SettingService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Wann eine Auszeit endet.
 *
 * Ohne Datenbank und ohne Uhr. Damit lässt sich „bis morgen früh" über beide Richtungen
 * der Zeitumstellung prüfen, ohne ein halbes Jahr zu warten.
 */
#[CoversClass(OverridePeriod::class)]
final class OverridePeriodTest extends TestCase
{
    public function testADurationCountsFromTheStart(): void
    {
        $end = $this->periods()->endOf($this->property(), $this->moment('2026-03-02 14:00:00'), OverrideEnding::Duration, 90);

        self::assertNotNull($end);
        self::assertSame('2026-03-02 15:30', $this->local($end));
    }

    public function testADurationWithoutMinutesYieldsNothing(): void
    {
        // Lieber kein Ende als ein geratenes: Eine Auszeit ohne Ablauf ist genau die, die
        // niemand mehr beendet.
        self::assertNull($this->periods()->endOf($this->property(), $this->moment('2026-03-02 14:00:00'), OverrideEnding::Duration));
        self::assertNull($this->periods()->endOf($this->property(), $this->moment('2026-03-02 14:00:00'), OverrideEnding::Duration, 0));
    }

    public function testAMomentIsTakenAsItIs(): void
    {
        $wanted = $this->moment('2026-03-02 18:00:00');
        $end = $this->periods()->endOf($this->property(), $this->moment('2026-03-02 14:00:00'), OverrideEnding::Moment, null, $wanted);

        self::assertSame($wanted, $end);
    }

    public function testAMomentBeforeTheStartYieldsNothing(): void
    {
        $end = $this->periods()->endOf(
            $this->property(),
            $this->moment('2026-03-02 14:00:00'),
            OverrideEnding::Moment,
            null,
            $this->moment('2026-03-02 13:00:00'),
        );

        self::assertNull($end);
        self::assertNull($this->periods()->endOf($this->property(), $this->moment('2026-03-02 14:00:00'), OverrideEnding::Moment));
    }

    public function testTomorrowMorningIsTheNextSevenOClock(): void
    {
        $end = $this->periods()->endOf($this->property(), $this->moment('2026-03-02 22:30:00'), OverrideEnding::TomorrowMorning);

        self::assertNotNull($end);
        self::assertSame('2026-03-03 07:00', $this->local($end));
    }

    public function testInTheNightTomorrowMorningIsTheSameMorning(): void
    {
        // „Bis morgen früh" um drei Uhr nachts meint denselben Morgen und nicht den
        // übernächsten Tag.
        $end = $this->periods()->endOf($this->property(), $this->moment('2026-03-03 03:00:00'), OverrideEnding::TomorrowMorning);

        self::assertNotNull($end);
        self::assertSame('2026-03-03 07:00', $this->local($end));
    }

    public function testTomorrowMorningSurvivesTheSwitchToSummerTime(): void
    {
        // In der Nacht zum 29. März 2026 springt die Uhr von 02:00 auf 03:00: Der Tag hat
        // 23 Stunden. „Plus 24 Stunden" träfe acht Uhr.
        $end = $this->periods()->endOf($this->property(), $this->moment('2026-03-28 22:00:00'), OverrideEnding::TomorrowMorning);

        self::assertNotNull($end);
        self::assertSame('2026-03-29 07:00', $this->local($end));
        self::assertSame('+02:00', $end->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('P'));
    }

    public function testTomorrowMorningSurvivesTheSwitchToWinterTime(): void
    {
        // In der Nacht zum 25. Oktober 2026 hat der Tag 25 Stunden.
        $end = $this->periods()->endOf($this->property(), $this->moment('2026-10-24 22:00:00'), OverrideEnding::TomorrowMorning);

        self::assertNotNull($end);
        self::assertSame('2026-10-25 07:00', $this->local($end));
        self::assertSame('+01:00', $end->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('P'));
    }

    public function testTheMorningHourFollowsTheSetting(): void
    {
        $end = $this->periods(5)->endOf($this->property(), $this->moment('2026-03-02 22:30:00'), OverrideEnding::TomorrowMorning);

        self::assertNotNull($end);
        self::assertSame('2026-03-03 05:00', $this->local($end));
    }

    private function periods(int $morningHour = 7): OverridePeriod
    {
        return new OverridePeriod($this->settings($morningHour));
    }

    /**
     * Ein Einstellungsdienst mit genau der einen Einstellung, um die es hier geht.
     */
    private function settings(int $morningHour): SettingService
    {
        $catalog = new SettingCatalog([
            'override.morning_hour' => [
                'type' => 'integer',
                'default' => (string) $morningHour,
                'group' => 'control',
                'scope' => 'global',
            ],
        ], ['control' => 'gauge']);

        $repository = $this->createStub(SettingRepository::class);
        $repository->method('findAll')->willReturn([]);

        return new SettingService($catalog, $repository, new MockClock());
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
    }

    private function moment(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, new \DateTimeZone('Europe/Berlin'));
    }

    private function local(\DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i');
    }
}
