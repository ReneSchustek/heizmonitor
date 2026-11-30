<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\HeatingInterval;
use App\Entity\Measurement;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\DetectionStage;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\HeatingIntervalRepository;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\HeatingDetector;
use App\Service\HeatingIntervals;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Das Fortschreiben der Heizintervalle aus der Messreihe.
 *
 * Der wichtigste Test ist der über die Wiederholbarkeit: Ohne sie wäre jede Korrektur am
 * Verfahren ein Risiko — und Korrekturen wird es geben.
 */
final class HeatingIntervalsTest extends KernelTestCase
{
    use CreatesStructure;

    private const string DAY = '2026-03-10';

    public function testItWritesAnIntervalWithRoomStageAndVersion(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->writeValves($device, '08:00', [0.0, 60.0, 60.0, 60.0, 0.0]);

        $written = $this->intervals()->rebuild($device, $this->moment('00:00'), $this->moment('23:59'));

        self::assertSame(1, $written);

        $interval = $this->stored()[0];

        self::assertSame('Wohnzimmer', $interval->getRoom()?->getName());
        self::assertSame(DetectionStage::Valve, $interval->getStage());
        self::assertSame(HeatingDetector::VERSION, $interval->getAlgorithm());
        self::assertSame(900, $interval->getSeconds());
        self::assertFalse($interval->isRunning());
    }

    public function testARepeatedRunYieldsTheSameIntervals(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->writeValves($device, '08:00', [0.0, 60.0, 60.0, 60.0, 0.0, 0.0, 70.0, 70.0, 70.0, 0.0]);

        $this->intervals()->rebuild($device, $this->moment('00:00'), $this->moment('23:59'));
        $first = $this->fingerprint($this->stored());

        $this->intervals()->rebuild($device, $this->moment('00:00'), $this->moment('23:59'));
        $second = $this->fingerprint($this->stored());

        // Verlustfrei wiederholbar: derselbe Zeitraum, dasselbe Ergebnis, keine Dublette.
        self::assertSame($first, $second);
        self::assertCount(2, $this->stored());
    }

    public function testAnIntervalReachingIntoTheWindowIsNotCutInTwo(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->writeValves($device, '23:40', [60.0, 60.0, 60.0, 60.0, 60.0, 60.0, 0.0]);

        $this->intervals()->rebuild($device, $this->moment('00:00'), $this->moment('23:59'));
        self::assertCount(1, $this->stored());

        // Eine Neuberechnung ab Mitternacht des Folgetages darf das Intervall von 23:40
        // nicht auseinanderschneiden — es beginnt davor und reicht hinein.
        $this->intervals()->rebuild($device, $this->moment('23:59')->modify('+1 minute'), $this->moment('23:59')->modify('+1 day'));

        self::assertCount(1, $this->stored());
        self::assertSame('23:40', $this->stored()[0]->getStartedAt()->setTimezone($this->zone())->format('H:i'));
    }

    public function testAnIntervalStillRunningIsStoredWithoutAnEnd(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->writeValves($device, '08:00', [60.0, 60.0, 60.0, 60.0]);

        $this->intervals()->rebuild($device, $this->moment('00:00'), $this->moment('23:59'));

        $interval = $this->stored()[0];

        self::assertTrue($interval->isRunning());
        self::assertNull($interval->getSeconds());
    }

    public function testAnIntervalKeepsTheRoomOfItsTime(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->writeValves($device, '08:00', [0.0, 60.0, 60.0, 60.0, 0.0]);
        $this->intervals()->rebuild($device, $this->moment('00:00'), $this->moment('23:59'));

        // Das Gerät zieht um. Das Intervall von damals bleibt im alten Raum.
        $bath = $this->createRoom($device->getRoom()?->getUnit() ?? self::fail('Kein Raum.'), 'Bad');
        $this->service(DeviceRooms::class)->place($device, $bath, $this->moment('20:00'));

        self::assertSame('Wohnzimmer', $this->stored()[0]->getRoom()?->getName());
    }

    public function testADeviceWithoutMeasurementsProducesNothing(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');

        self::assertSame(0, $this->intervals()->rebuild($device, $this->moment('00:00'), $this->moment('23:59')));
        self::assertSame([], $this->stored());
    }

    public function testTheWholePropertyCanBeRecalculatedAtOnce(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->writeValves($device, '08:00', [0.0, 60.0, 60.0, 60.0, 0.0]);

        $written = $this->intervals()->rebuildProperty(
            $device->getConnection()->getProperty(),
            $this->moment('00:00'),
            $this->moment('23:59'),
        );

        self::assertSame(1, $written);
    }

    public function testTheRecentRunPicksUpTheLatestValues(): void
    {
        self::bootKernel();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->writeValvesAt($device, new \DateTimeImmutable('-40 minutes'), [0.0, 60.0, 60.0, 60.0, 0.0]);

        self::assertSame(1, $this->intervals()->refresh($device));
    }

    /**
     * @param list<HeatingInterval> $intervals
     *
     * @return list<string>
     */
    private function fingerprint(array $intervals): array
    {
        return array_map(
            static fn (HeatingInterval $interval): string => \sprintf(
                '%s-%s-%d',
                $interval->getStartedAt()->format('c'),
                $interval->getEndedAt()?->format('c') ?? 'offen',
                $interval->getSeconds() ?? 0,
            ),
            $intervals,
        );
    }

    /**
     * @return list<HeatingInterval>
     */
    private function stored(): array
    {
        /** @var list<HeatingInterval> $intervals */
        $intervals = $this->service(HeatingIntervalRepository::class)->findBy([], ['startedAt' => 'ASC']);

        return $intervals;
    }

    /**
     * @param list<float> $valves
     */
    private function writeValves(SmartHomeDevice $device, string $start, array $valves): void
    {
        $this->writeValvesAt($device, $this->moment($start), $valves);
    }

    /**
     * @param list<float> $valves
     */
    private function writeValvesAt(SmartHomeDevice $device, \DateTimeImmutable $start, array $valves): void
    {
        $measurements = [];

        foreach ($valves as $index => $valve) {
            $measurements[] = new Measurement(
                $device,
                $start->modify(\sprintf('+%d minutes', $index * 5)),
                MeasurementMetric::Valve,
                $valve,
            );
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function moment(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::DAY.' '.$time.':00', $this->zone());
    }

    private function zone(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }

    private function intervals(): HeatingIntervals
    {
        return $this->service(HeatingIntervals::class);
    }

    private function deviceInRoom(string $name): SmartHomeDevice
    {
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), $name);

        $connection = new SmartHomeConnection(
            $property,
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        // Übernommen ohne Raum und danach zugeordnet: Die Zuordnung muss vor den
        // Messwerten beginnen, sonst gehört ein Intervall von damals in keinen Raum.
        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $room, $this->moment('00:00')->modify('-1 day'));

        return $device;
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
