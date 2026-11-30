<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\HeatingInterval;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\DetectionStage;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\HeatingIntervalRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\HeatingActivityReader;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\DetectedInterval;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Heizdauer je Tag.
 *
 * Der Fall, um den es geht, ist die Nacht. Ein Intervall von 22 bis 2 Uhr gehört zu
 * zwei Tagen. Wer es dem Starttag zuschlägt, verbucht vier Stunden auf den Vorabend und
 * findet am nächsten Morgen einen Tag ohne Heizung — die Tagesbilanz wäre falsch, und die
 * Zeichnung darüber ebenso.
 *
 * Die Tage sind die des Objekts. In UTC gerechnet begänne der Tag in Berlin im Sommer um
 * zwei Uhr nachts.
 */
final class HeatingActivityPerDayTest extends KernelTestCase
{
    use CreatesStructure;

    private const string ZONE = 'Europe/Berlin';

    public function testSplitsAnIntervalAcrossMidnightBetweenBothDays(): void
    {
        self::bootKernel();
        [$device, $room] = $this->deviceInRoom();

        // 22:00 bis 02:00 Ortszeit: zwei Stunden auf den ersten Tag, zwei auf den zweiten.
        $this->interval($device, $room, '2026-01-10 22:00', '2026-01-11 02:00');

        $days = $this->read($room, '2026-01-10', '2026-01-12');

        self::assertSame(7200, $days['2026-01-10'] ?? null);
        self::assertSame(7200, $days['2026-01-11'] ?? null);
    }

    public function testCountsOnlyThePartInsideTheChosenPeriod(): void
    {
        self::bootKernel();
        [$device, $room] = $this->deviceInRoom();

        // Das Intervall beginnt vor dem Zeitraum. Nur sein Anteil darin zählt.
        $this->interval($device, $room, '2026-01-09 22:00', '2026-01-10 03:00');

        $days = $this->read($room, '2026-01-10', '2026-01-11');

        self::assertArrayNotHasKey('2026-01-09', $days);
        self::assertSame(10800, $days['2026-01-10'] ?? null);
    }

    public function testADayWithoutHeatingDoesNotAppear(): void
    {
        self::bootKernel();
        [$device, $room] = $this->deviceInRoom();

        $this->interval($device, $room, '2026-01-10 08:00', '2026-01-10 09:00');

        $days = $this->read($room, '2026-01-10', '2026-01-13');

        // Kein Eintrag heißt „hier lag kein Intervall". Ob an dem Tag gemessen wurde, ist
        // eine andere Frage — sie wird an anderer Stelle beantwortet.
        self::assertSame(['2026-01-10'], array_keys($days));
    }

    public function testAddsUpSeveralIntervalsOfOneDay(): void
    {
        self::bootKernel();
        [$device, $room] = $this->deviceInRoom();

        $this->interval($device, $room, '2026-01-10 06:00', '2026-01-10 07:30');
        $this->interval($device, $room, '2026-01-10 18:00', '2026-01-10 19:00');

        self::assertSame(9000, $this->read($room, '2026-01-10', '2026-01-11')['2026-01-10'] ?? null);
    }

    public function testDevicesOfOneRoomHeatingAtTheSameTimeCountOnce(): void
    {
        self::bootKernel();
        [$device, $room, $second] = $this->deviceInRoom();

        $this->interval($device, $room, '2026-01-10 06:00', '2026-01-10 09:00');
        $this->interval($second, $room, '2026-01-10 08:00', '2026-01-10 10:00');

        // Vier Stunden war es warm gestellt, nicht fünf.
        self::assertSame(14400, $this->read($room, '2026-01-10', '2026-01-11')['2026-01-10'] ?? null);

        $summary = $this->service(HeatingActivityReader::class)->between(
            $room->getProperty(),
            new \DateTimeImmutable('2026-01-10 00:00', new \DateTimeZone(self::ZONE)),
            new \DateTimeImmutable('2026-01-11 00:00', new \DateTimeZone(self::ZONE)),
        )[(int) $room->getId()] ?? null;

        self::assertSame(14400, $summary?->seconds);
    }

    /**
     * @return array<string, int> Tag → Sekunden
     */
    private function read(Room $room, string $from, string $until): array
    {
        $reader = $this->service(HeatingActivityReader::class);
        $days = $reader->perDay(
            $room->getProperty(),
            new \DateTimeImmutable($from.' 00:00', new \DateTimeZone(self::ZONE)),
            new \DateTimeImmutable($until.' 00:00', new \DateTimeZone(self::ZONE)),
        );

        return $days[(int) $room->getId()] ?? [];
    }

    private function interval(SmartHomeDevice $device, Room $room, string $from, string $until): void
    {
        $zone = new \DateTimeZone(self::ZONE);

        $this->service(HeatingIntervalRepository::class)->saveAll([new HeatingInterval(
            $device,
            $room,
            new DetectedInterval(
                new \DateTimeImmutable($from, $zone),
                new \DateTimeImmutable($until, $zone),
                DetectionStage::Valve,
                valveAverage: 60.0,
            ),
            'v1',
        )]);
    }

    /**
     * @return array{SmartHomeDevice, Room, SmartHomeDevice}
     */
    private function deviceInRoom(): array
    {
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Bad');

        $connection = new SmartHomeConnection(
            $property,
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $devices = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null, 'fake-2' => null]);

        return [$devices[0], $room, $devices[1]];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
