<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\SmartHomeConnection;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Message\PollConnection;
use App\Message\UpdateHeatingIntervals;
use App\MessageHandler\PollConnectionHandler;
use App\Port\Exception\NotReachableException;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ConnectionPoller;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingBus;
use App\Tests\Support\RecordingLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Abfrage einer einzelnen Verbindung als Auftrag.
 *
 * Sie ist die Stelle, an der aus dem Zeitplan tatsächlich Daten werden.
 */
final class PollConnectionHandlerTest extends KernelTestCase
{
    use CreatesStructure;

    private RecordingLogger $logger;
    private RecordingBus $bus;

    public function testItPollsAndWritesMeasurements(): void
    {
        self::bootKernel();
        $connection = $this->prepared();

        $this->handler()(new PollConnection((int) $connection->getId()));

        self::assertNotSame([], $this->service(MeasurementRepository::class)->findAll());
    }

    public function testFreshValuesOrderTheIntervalsToBeUpdated(): void
    {
        self::bootKernel();
        $connection = $this->prepared();

        $this->handler()(new PollConnection((int) $connection->getId()));

        // In eigener Nachricht: Ein Fehler beim Ableiten darf die eben geschriebene
        // Messreihe nicht gefährden.
        self::assertCount(1, $this->bus->dispatched());
        self::assertInstanceOf(UpdateHeatingIntervals::class, $this->bus->dispatched()[0]);
    }

    public function testAFailedPollOrdersNothing(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $this->service(FakeSmartHomeProvider::class)->failWith(new NotReachableException('Kein Weg dorthin.'));

        $this->handler()(new PollConnection((int) $connection->getId()));

        // Ohne neue Werte gibt es nichts abzuleiten.
        self::assertSame([], $this->bus->dispatched());
    }

    public function testAnOrderForAVanishedConnectionIsNoError(): void
    {
        self::bootKernel();

        // Zwischen Auftrag und Verarbeitung kann jemand die Verbindung entfernt haben. Das
        // ist kein Fehler — es gibt nur nichts mehr zu tun.
        $this->handler()(new PollConnection(999_999));

        self::assertSame('', $this->logger->everythingWritten());
    }

    public function testTheLogNamesNoCredentials(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $connection->setUsername('monitor');
        $connection->setPassword('geheim');

        $this->handler()(new PollConnection((int) $connection->getId()));

        $written = $this->logger->everythingWritten();

        self::assertNotSame('', $written);
        self::assertStringNotContainsString('geheim', $written);
    }

    private function handler(): PollConnectionHandler
    {
        $this->logger = new RecordingLogger();
        $this->bus = new RecordingBus();

        return new PollConnectionHandler(
            $this->service(SmartHomeConnectionRepository::class),
            $this->service(ConnectionPoller::class),
            $this->bus,
            $this->logger,
        );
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
        $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null]);

        return $connection;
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
