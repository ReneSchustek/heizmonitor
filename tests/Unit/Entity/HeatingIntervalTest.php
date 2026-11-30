<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\HeatingInterval;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Enum\DetectionStage;
use App\ValueObject\DetectedInterval;
use PHPUnit\Framework\TestCase;

/**
 * Der gespeicherte Heizzeitraum.
 *
 * Er ist abgeleitet und trägt deshalb beides mit sich: die Stufe, auf die sich die
 * Erkennung gestützt hat, und die Fassung des Verfahrens. Ohne sie stünden Intervalle aus
 * zwei Verfahren nebeneinander, ohne dass es jemand sähe.
 */
final class HeatingIntervalTest extends TestCase
{
    public function testItTakesEveryNumberOfTheDetection(): void
    {
        $interval = $this->interval(new DetectedInterval(
            $this->moment('08:00'),
            $this->moment('09:30'),
            DetectionStage::Valve,
            21.5,
            18.2,
            20.4,
            43.5,
            80.0,
        ));

        self::assertNull($interval->getId());
        self::assertSame('Wohnzimmer', $interval->getRoom()?->getName());
        self::assertSame('Thermostat', $interval->getDevice()->getName());
        self::assertSame(DetectionStage::Valve, $interval->getStage());
        self::assertSame('v1', $interval->getAlgorithm());
        self::assertSame(5400, $interval->getSeconds());
        self::assertEqualsWithDelta(21.5, $interval->getTargetAverage(), 0.001);
        self::assertEqualsWithDelta(18.2, $interval->getTemperatureStart(), 0.001);
        self::assertEqualsWithDelta(20.4, $interval->getTemperatureEnd(), 0.001);
        self::assertEqualsWithDelta(43.5, $interval->getValveAverage(), 0.001);
        self::assertEqualsWithDelta(80.0, $interval->getValveMaximum(), 0.001);
        self::assertFalse($interval->isInterrupted());
        self::assertFalse($interval->isRunning());
    }

    public function testWhatWasNotMeasuredStaysEmpty(): void
    {
        $interval = $this->interval(new DetectedInterval($this->moment('08:00'), $this->moment('08:30'), DetectionStage::Reported));

        // Ein Gerät ohne Ventilrückmeldung bekommt keine Null, sondern gar keinen Wert.
        self::assertNull($interval->getValveAverage());
        self::assertNull($interval->getValveMaximum());
        self::assertNull($interval->getTargetAverage());
        self::assertNull($interval->getTemperatureStart());
        self::assertNull($interval->getTemperatureEnd());
    }

    public function testARunningIntervalHasNoEndAndNoDuration(): void
    {
        $interval = $this->interval(new DetectedInterval($this->moment('08:00'), null, DetectionStage::Valve));

        self::assertTrue($interval->isRunning());
        self::assertNull($interval->getEndedAt());
        self::assertNull($interval->getSeconds());
    }

    public function testAnUpdateKeepsTheStartAndTakesTheRest(): void
    {
        $interval = $this->interval(new DetectedInterval($this->moment('08:00'), null, DetectionStage::Valve));

        $interval->apply(new DetectedInterval($this->moment('08:00'), $this->moment('08:45'), DetectionStage::Valve, interrupted: true));

        // Der Beginn ist der Schlüssel, über den das Intervall wiedergefunden wird.
        self::assertSame('08:00', $interval->getStartedAt()->setTimezone($this->zone())->format('H:i'));
        self::assertSame(2700, $interval->getSeconds());
        self::assertTrue($interval->isInterrupted());
    }

    private function interval(DetectedInterval $detected): HeatingInterval
    {
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
        $device = new SmartHomeDevice(
            new SmartHomeConnection($property, 'Anlage', 'fake', 'http://anlage.example'),
            'fake-1',
            'Thermostat',
        );

        return new HeatingInterval($device, new Room(new Unit($property, 'Wohnung'), 'Wohnzimmer', 1), $detected, 'v1');
    }

    private function moment(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-03-10 '.$time.':00', $this->zone());
    }

    private function zone(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }
}
