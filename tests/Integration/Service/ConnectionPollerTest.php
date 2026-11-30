<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\SmartHomeConnection;
use App\Enum\ConnectionState;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Exception\NotReachableException;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ConnectionPoller;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;

/**
 * Der Abfragedurchlauf einer Verbindung.
 *
 * Die wichtigste Zusage steht im Test zum Fehlschlag: Auch dann wird der nächste Termin
 * gesetzt. Ohne das bliebe eine ausgefallene Anlage dauerhaft fällig, und der Zeitplan
 * drehte sich nur noch um sie.
 */
final class ConnectionPollerTest extends KernelTestCase
{
    use CreatesStructure;

    public function testAPollWritesMeasurementsForEveryDevice(): void
    {
        self::bootKernel();
        $connection = $this->prepared();

        $result = $this->poller()->poll($connection);

        self::assertTrue($result->successful);
        self::assertSame(4, $result->devices);
        self::assertGreaterThan(0, $result->written);
        self::assertNotSame([], $this->measurements()->findAll());
    }

    public function testASuccessfulPollSetsTheStateAndTheNextDate(): void
    {
        self::bootKernel();
        $connection = $this->prepared();

        $this->poller()->poll($connection);

        self::assertSame(ConnectionState::Ok, $connection->getState());
        self::assertNotNull($connection->getNextPollAt());
        self::assertFalse($connection->isDue($this->now()));
    }

    public function testAFailedPollAlsoSetsTheNextDate(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $this->provider()->failWith(new NotReachableException('Kein Weg dorthin.'));

        $result = $this->poller()->poll($connection);

        self::assertFalse($result->successful);
        self::assertSame(1, $connection->getConsecutiveFailures());
        // Ohne Termin liefe die Verbindung in eine Endlosschleife fälliger Abfragen.
        self::assertNotNull($connection->getNextPollAt());
        self::assertFalse($connection->isDue($this->now()));
    }

    public function testAFailedPollWritesNoMeasurement(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $this->provider()->failWith(new NotReachableException('Kein Weg dorthin.'));

        $this->poller()->poll($connection);

        self::assertSame([], $this->measurements()->findAll());
    }

    public function testTheOwnIntervalOfAConnectionWins(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $connection->setPollInterval('PT30M');

        $before = $this->now();
        $this->poller()->poll($connection);

        $next = $connection->getNextPollAt();

        self::assertNotNull($next);
        self::assertGreaterThan($before->modify('+29 minutes'), $next);
    }

    public function testASecondPollAtTheSameMomentWritesNothingTwice(): void
    {
        self::bootKernel();
        // Die Uhr steht still. Mit der laufenden hinge die Prüfung daran, ob beide Abfragen
        // in dieselbe Sekunde fallen; auf einem ausgelasteten Rechner tun sie das nicht, und
        // der Fehlschlag hätte nichts mit der Sache zu tun.
        $this->freezeClock();
        $connection = $this->prepared();

        $first = $this->poller()->poll($connection);
        $second = $this->poller()->poll($connection);

        // Die Attrappe liefert im selben Augenblick dieselben Werte — und derselbe Punkt
        // entsteht nicht zweimal.
        self::assertGreaterThan(0, $first->written);
        self::assertSame(0, $second->written);
    }

    public function testADeactivatedDeviceIsNotPolled(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $devices = $this->devices()->findFor($connection);
        $devices[0]->setActive(false);
        $this->devices()->save($devices[0]);

        $result = $this->poller()->poll($connection);

        self::assertSame(3, $result->devices);
        self::assertSame([], $this->measurements()->findBy(['device' => $devices[0]]));
    }

    public function testAConnectionThatIsAlreadyBeingPolledIsLeftAlone(): void
    {
        self::bootKernel();
        $connection = $this->prepared();

        // Ein zweiter Arbeiter brächte doppelte Last und zwei Schreibversuche auf denselben
        // Punkt; deshalb lässt er die Verbindung aus, statt zu warten.
        $lock = $this->service(LockFactory::class)->createLock(\sprintf('poll-connection-%d', (int) $connection->getId()), 300);
        $lock->acquire();

        $result = $this->poller()->poll($connection);

        self::assertTrue($result->successful, 'Nicht abgefragt ist kein Fehlschlag.');
        self::assertSame('poll.locked', $result->problem);
        self::assertSame(0, $result->written);

        $lock->release();
    }

    private function prepared(): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $discovery = $this->service(DeviceDiscovery::class);
        $selection = [];

        foreach ($discovery->offers($connection) as $offer) {
            $selection[$offer->candidate->externalId] = null;
        }

        $discovery->adopt($connection, $selection);

        return $connection;
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    /**
     * Hält die Uhr an, bevor der erste Dienst daraus gebaut wird.
     *
     * Ein Messwert wird auf ganze Sekunden abgelegt; zwei Abfragen in derselben Sekunde
     * ergeben deshalb keinen zweiten Punkt. Ob das zutrifft, darf nicht davon abhängen, wie
     * schnell der Rechner gerade ist.
     */
    private function freezeClock(): void
    {
        static::getContainer()->set(ClockInterface::class, new MockClock('2026-09-03 10:00:00'));
    }

    private function poller(): ConnectionPoller
    {
        return $this->service(ConnectionPoller::class);
    }

    private function devices(): SmartHomeDeviceRepository
    {
        return $this->service(SmartHomeDeviceRepository::class);
    }

    private function measurements(): MeasurementRepository
    {
        return $this->service(MeasurementRepository::class);
    }

    private function provider(): FakeSmartHomeProvider
    {
        return $this->service(FakeSmartHomeProvider::class);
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
