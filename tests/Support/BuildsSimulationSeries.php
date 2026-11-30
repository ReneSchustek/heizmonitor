<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\DailyStatistic;
use App\Entity\HeatingInterval;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Unit;
use App\Entity\WeatherMeasurement;
use App\Enum\DetectionStage;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\HeatingIntervalRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\WeatherMeasurementRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\ValueObject\DetectedInterval;
use App\ValueObject\StatisticValues;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Eine Messreihe, aus der die Simulation etwas machen kann.
 *
 * Die Zahlen sind von Hand nachrechenbar gewählt. Bei 22 Grad braucht der Raum 60
 * Heizminuten je Heizgradtag, bei 20 Grad deren 30 — zwei Grad weniger halbieren die
 * Heizdauer. Wer das nicht auf einem Blatt Papier nachvollziehen kann, kann es auch nicht
 * widerlegen.
 *
 * Eine Reihe, zwei Prüfstrecken. Der Dienst und die Ansicht brauchen dieselbe Grundlage;
 * zwei Fassungen liefen nach der ersten Änderung auseinander.
 */
trait BuildsSimulationSeries
{
    use CreatesStructure;

    /** Zehn Heizgradtage je Tag: zehn Grad draußen bei Heizgrenze 15 und Bezug 20. */
    private const float MEAN = 10.0;
    /** Heizgradtage je Tag, wie sie aus dem Tagesmittel folgen: 20 Grad Bezug minus 10. */
    private const float DEGREE_DAYS = 10.0;

    /** Wie viele Tage die Reihe umfasst — die Mindestzahl der Stützpunkte. */
    private const int DAYS = 30;

    private Unit $unit;

    private Room $room;

    private SmartHomeDevice $device;

    /**
     * Dreißig Tage: abwechselnd 20 und 22 Grad Soll, je zehn Heizgradtage.
     *
     * Der letzte Tag steht auf 22 Grad — das ist der Ausgangswert jeder Simulation über
     * diesen Raum.
     */
    private function buildSeries(bool $spread = true, int $days = self::DAYS): void
    {
        $property = $this->createProperty('Haus');
        $this->unit = $this->createUnit($property, 'Wohnung');
        $this->room = $this->createRoom($this->unit, 'Wohnzimmer');
        $this->room->setArea('30.00');
        $this->service(RoomRepository::class)->save($this->room);
        $this->device = $this->deviceIn($this->room);

        $manager = $this->service(EntityManagerInterface::class);
        $intervals = [];
        $weather = [];

        for ($index = 0; $index < $days; ++$index) {
            $day = $this->today()->modify(\sprintf('-%d days', $days + 5 - $index));
            $target = $spread ? (0 === $index % 2 ? 20.0 : 22.0) : 21.0;
            $minutes = $spread ? (0 === $index % 2 ? 30.0 : 60.0) : 45.0;

            $weather[] = $this->measurementFor($day);
            $manager->persist($this->statisticFor($day, $target));
            $intervals[] = $this->intervalFor($day, (int) round($minutes * self::DEGREE_DAYS * 60));
        }

        $this->service(WeatherMeasurementRepository::class)->saveAll($weather);
        $this->service(HeatingIntervalRepository::class)->saveAll($intervals);
        $manager->flush();
    }

    /**
     * Eine Wetterreihe mit einem festen Tagesmittel.
     */
    private function weatherBetween(\DateTimeImmutable $from, int $days, float $mean): void
    {
        $measurements = [];

        for ($index = 0; $index < $days; ++$index) {
            $measurements[] = $this->measurementFor($from->modify(\sprintf('+%d days', $index)), $mean);
        }

        $this->service(WeatherMeasurementRepository::class)->saveAll($measurements);
    }

    private function measurementFor(\DateTimeImmutable $day, float $mean = self::MEAN): WeatherMeasurement
    {
        $measurement = new WeatherMeasurement(
            $this->unit->getProperty(),
            $day,
            $mean,
            $mean - 3.0,
            $mean + 3.0,
            'test',
            $this->today(),
        );
        $measurement->setDegreeDays(max(0.0, 20.0 - $mean), 15.0, 20.0);

        return $measurement;
    }

    private function statisticFor(\DateTimeImmutable $day, float $target): DailyStatistic
    {
        return new DailyStatistic(
            $day,
            new StatisticValues(288, '21.00', '20.00', '22.00', '21.00', number_format($target, 2, '.', '')),
            'v1',
            $this->today(),
            null,
            $this->room,
        );
    }

    private function intervalFor(\DateTimeImmutable $day, int $seconds): HeatingInterval
    {
        // Nicht um Mitternacht: Über eine Uhrumstellung hinweg stimmte die von Hand gerechnete
        // Stundenzahl nicht mehr, und die Tests schlügen in den Wochen danach fehl.
        $start = $day->setTime(4, 0);

        return new HeatingInterval(
            $this->device,
            $this->room,
            new DetectedInterval($start, $start->modify(\sprintf('+%d seconds', $seconds)), DetectionStage::Valve),
            'v1',
        );
    }

    private function deviceIn(Room $room): SmartHomeDevice
    {
        $connection = new SmartHomeConnection(
            $room->getProperty(),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $room, $this->today()->modify('-3 years'));

        return $device;
    }

    /**
     * Mitternacht heute in der Zeitzone des Objekts.
     */
    private function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today', new \DateTimeZone('Europe/Berlin'));
    }
}
