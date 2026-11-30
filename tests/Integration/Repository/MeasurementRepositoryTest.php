<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Tests\Support\CreatesStructure;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Auswertung der Messreihen je Raum.
 *
 * Zwei Fragen entscheidet dieser Test: Steht ein alter Wert nach einem Umzug noch im
 * richtigen Raum — und bleibt die Auskunft schnell, wenn der Bestand wächst?
 */
final class MeasurementRepositoryTest extends KernelTestCase
{
    use CreatesStructure;

    /**
     * Zielwert in Sekunden für die Frage nach den letzten 24 Stunden je Raum.
     *
     * Gemessen auf einem Einplatinenrechner in der vollen Testreihe: 0,22 s. Das Doppelte lässt
     * Raum für Last nebenher; ein Rückschritt wie eine Abfrage ohne Index liegt weit darüber.
     */
    private const float BUDGET_SECONDS = 0.5;

    /** Bestandsgröße, bei der die Frage noch innerhalb des Zielwerts bleiben muss. */
    private const int MANY = 100_000;

    public function testItGroupsByTheRoomOfThatMoment(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $winter = $this->room($property, 'Wohnzimmer');
        $summer = $this->room($property, 'Bad');

        $this->rooms()->place($device, $winter, new \DateTimeImmutable('2026-01-01 00:00:00'));
        $this->insert($device, new \DateTimeImmutable('2026-02-01 12:00:00'), 19.0);

        $this->rooms()->place($device, $summer, new \DateTimeImmutable('2026-06-01 00:00:00'));
        $this->insert($device, new \DateTimeImmutable('2026-07-01 12:00:00'), 23.0);

        $rows = $this->measurements()->perRoomSince($property, new \DateTimeImmutable('2026-01-01 00:00:00'));
        $byRoom = [];

        foreach ($rows as $row) {
            $byRoom[$row['name']] = $row['average'];
        }

        // Der Wert vom Februar bleibt im Wohnzimmer, obwohl das Gerät im Juni umgezogen ist.
        self::assertEqualsWithDelta(19.0, $byRoom['Wohnzimmer'] ?? 0.0, 0.001);
        self::assertEqualsWithDelta(23.0, $byRoom['Bad'] ?? 0.0, 0.001);
    }

    public function testAMeasurementWithoutAnAssignmentIsNotCountedIntoAnyRoom(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();

        $this->insert($device, new \DateTimeImmutable('2026-02-01 12:00:00'), 19.0);

        // Ein Gerät ohne Raum hat keinen Raum. Es in einen zu rechnen, wäre eine
        // Behauptung, die niemand aufgestellt hat.
        self::assertSame([], $this->measurements()->perRoomSince($property, new \DateTimeImmutable('2026-01-01 00:00:00')));
    }

    public function testTheQuestionOfTheLastDayStaysFastWithAHundredThousandValues(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $since = new \DateTimeImmutable('-24 hours');

        $this->rooms()->place($device, $this->room($property, 'Wohnzimmer'), new \DateTimeImmutable('-1 year'));
        $this->bulkInsert($device, self::MANY);

        // Der schnellste von drei Läufen: Ein einzelner misst den kalten Zwischenspeicher und die
        // Last nebenher mit, auf schwacher Hardware mitten in der vollen Testreihe merklich.
        $elapsed = INF;
        $rows = [];

        for ($run = 0; $run < 3; ++$run) {
            $started = microtime(true);
            $rows = $this->measurements()->perRoomSince($property, $since);
            $elapsed = min($elapsed, microtime(true) - $started);
        }

        self::assertNotSame([], $rows);
        self::assertLessThan(self::BUDGET_SECONDS, $elapsed, \sprintf('Die Abfrage brauchte %.3f Sekunden.', $elapsed));
    }

    private function insert(SmartHomeDevice $device, \DateTimeImmutable $moment, float $value): void
    {
        $this->measurements()->saveAll([
            new Measurement($device, $moment, MeasurementMetric::Temperature, $value),
        ]);
    }

    /**
     * Schreibt den Bestand über die Datenbankebene: Hunderttausend Entitäten durch den
     * Objektspeicher zu schieben, misst dessen Geschwindigkeit und nicht die der Abfrage.
     */
    private function bulkInsert(SmartHomeDevice $device, int $count): void
    {
        $connection = $this->service(Connection::class);
        $moment = new \DateTimeImmutable('-23 hours');
        $rows = [];

        for ($number = 0; $number < $count; ++$number) {
            $at = $moment->modify(\sprintf('+%d seconds', $number))->format('Y-m-d H:i:sP');
            $rows[] = \sprintf("(%d, '%s', 'temperature', %0.3f, '°C', 'measured')", (int) $device->getId(), $at, 18.0 + ($number % 50) / 10);

            if (0 === \count($rows) % 5000) {
                $this->flushRows($connection, $rows);
                $rows = [];
            }
        }

        $this->flushRows($connection, $rows);
        $connection->executeStatement('ANALYZE app_measurement');
    }

    /**
     * @param list<string> $rows
     */
    private function flushRows(Connection $connection, array $rows): void
    {
        if ([] === $rows) {
            return;
        }

        $connection->executeStatement(
            'INSERT INTO app_measurement (device_id, measured_at, metric, value, unit, origin) VALUES '.implode(',', $rows)
        );
    }

    private function device(): SmartHomeDevice
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
    }

    private function room(Property $property, string $name): Room
    {
        return $this->createRoom($this->createUnit($property, 'Wohnung '.$name), $name);
    }

    private function rooms(): DeviceRooms
    {
        return $this->service(DeviceRooms::class);
    }

    private function measurements(): MeasurementRepository
    {
        return $this->service(MeasurementRepository::class);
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
