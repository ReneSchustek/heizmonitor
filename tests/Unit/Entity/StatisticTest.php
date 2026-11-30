<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\DailyStatistic;
use App\Entity\MonthlyStatistic;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\ValueObject\StatisticValues;
use PHPUnit\Framework\TestCase;

/**
 * Die Kennzahlensätze.
 *
 * Entweder das Gerät oder der Raum ist gesetzt, nie beides. Ein Satz beantwortet
 * entweder „was hat dieses Gerät gemessen" oder „wie war es in diesem Raum"; beides in
 * einer Zeile hieße, zwei Fragen mit derselben Zahl zu beantworten.
 */
final class StatisticTest extends TestCase
{
    private const string ALGORITHM = 'v1';

    public function testADailySetBelongsEitherToADeviceOrToARoom(): void
    {
        $device = $this->device();
        $room = $this->room();

        $ofDevice = new DailyStatistic($this->day(), $this->values(), self::ALGORITHM, $this->computedAt(), $device);
        $ofRoom = new DailyStatistic($this->day(), $this->values(), self::ALGORITHM, $this->computedAt(), room: $room);

        self::assertSame($device, $ofDevice->getDevice());
        self::assertNull($ofDevice->getRoom());
        self::assertSame($room, $ofRoom->getRoom());
        self::assertNull($ofRoom->getDevice());
    }

    public function testADailySetCarriesItsDayItsNumbersAndTheVersionOfTheProcedure(): void
    {
        $statistic = new DailyStatistic($this->day(), $this->values(), self::ALGORITHM, $this->computedAt(), $this->device());

        self::assertNull($statistic->getId());
        self::assertSame('2026-03-10', $statistic->getDay()->format('Y-m-d'));
        self::assertSame(288, $statistic->getValues()->samples);
        self::assertSame(self::ALGORITHM, $statistic->getAlgorithm());
        self::assertSame('2026-03-11 02:15', $statistic->getComputedAt()->format('Y-m-d H:i'));
    }

    public function testAMonthlySetNamesOutOfHowManyDaysItWasBuilt(): void
    {
        $statistic = new MonthlyStatistic(
            new \DateTimeImmutable('2026-03-01'),
            $this->values(),
            28,
            self::ALGORITHM,
            $this->computedAt(),
            $this->device(),
        );

        // Ein Monatsmittel aus drei Tagen ist etwas anderes als eines aus dreißig.
        self::assertNull($statistic->getId());
        self::assertSame(28, $statistic->getDays());
        self::assertSame('2026-03-01', $statistic->getMonth()->format('Y-m-d'));
        self::assertSame(self::ALGORITHM, $statistic->getAlgorithm());
        self::assertSame($this->values()->samples, $statistic->getValues()->samples);
        self::assertSame('2026-03-11 02:15', $statistic->getComputedAt()->format('Y-m-d H:i'));
    }

    public function testAMonthlySetBelongsEitherToADeviceOrToARoom(): void
    {
        $room = $this->room();

        $statistic = new MonthlyStatistic(
            new \DateTimeImmutable('2026-03-01'),
            $this->values(),
            28,
            self::ALGORITHM,
            $this->computedAt(),
            room: $room,
        );

        self::assertSame($room, $statistic->getRoom());
        self::assertNull($statistic->getDevice());
    }

    private function values(): StatisticValues
    {
        return new StatisticValues(288, '20.50');
    }

    private function day(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-03-10');
    }

    private function computedAt(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-03-11 02:15:00');
    }

    private function device(): SmartHomeDevice
    {
        return new SmartHomeDevice(
            new SmartHomeConnection($this->property(), 'Anlage', 'fake', 'http://anlage.example'),
            'fake-1',
            'Wohnzimmer',
        );
    }

    private function room(): Room
    {
        return new Room(new Unit($this->property(), 'Wohnung'), 'Bad', 1);
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
    }
}
