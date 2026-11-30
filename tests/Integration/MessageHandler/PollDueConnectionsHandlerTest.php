<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\SmartHomeConnection;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Message\PollConnection;
use App\Message\PollDueConnections;
use App\MessageHandler\PollDueConnectionsHandler;
use App\Repository\SmartHomeConnectionRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingBus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Der Anstoß, der die fälligen Verbindungen findet.
 *
 * Er fragt selbst nichts ab: Ein Handler, der zwanzig Anlagen der Reihe nach befragt, steht
 * bei der ersten, die nicht antwortet, für sein ganzes Zeitlimit still.
 */
final class PollDueConnectionsHandlerTest extends KernelTestCase
{
    use CreatesStructure;

    public function testEveryDueConnectionGetsItsOwnOrder(): void
    {
        self::bootKernel();
        $first = $this->connection('Erste');
        $second = $this->connection('Zweite');

        $bus = new RecordingBus();
        $this->handler($bus)(new PollDueConnections());

        // Geprüft wird gegen die eigenen Verbindungen: In der Prüfdatenbank stehen die
        // der übrigen Prüfungen daneben, und die gehen diesen Test nichts an.
        self::assertContains((int) $first->getId(), self::ordered($bus));
        self::assertContains((int) $second->getId(), self::ordered($bus));
    }

    public function testAConnectionThatIsNotDueYetIsLeftAlone(): void
    {
        self::bootKernel();
        $connection = $this->connection('Später');
        $connection->scheduleNextPoll($this->now(), new \DateInterval('PT30M'));
        $this->connections()->save($connection);

        $bus = new RecordingBus();
        $this->handler($bus)(new PollDueConnections());

        self::assertNotContains((int) $connection->getId(), self::ordered($bus));
    }

    public function testADisturbedConnectionIsNotOrderedAtAll(): void
    {
        self::bootKernel();
        $connection = $this->connection('Gestört');
        $connection->failed('poll.failed', 1);
        $this->connections()->save($connection);

        $bus = new RecordingBus();
        $this->handler($bus)(new PollDueConnections());

        // Die Bremse aus dem Verbindungszustand wirkt auch hier: Sonst liefe die Anwendung
        // stundenlang gegen eine ausgeschaltete Anlage.
        self::assertNotContains((int) $connection->getId(), self::ordered($bus));
    }

    public function testASwitchedOffConnectionIsNotOrderedEither(): void
    {
        self::bootKernel();
        $connection = $this->connection('Abgeschaltet');
        $connection->setActive(false);
        $this->connections()->save($connection);

        $bus = new RecordingBus();
        $this->handler($bus)(new PollDueConnections());

        self::assertNotContains((int) $connection->getId(), self::ordered($bus));
    }

    /**
     * @return list<int>
     */
    private static function ordered(RecordingBus $bus): array
    {
        return array_map(
            static fn (object $message): int => $message instanceof PollConnection ? $message->connectionId : 0,
            $bus->dispatched(),
        );
    }

    private function handler(RecordingBus $bus): PollDueConnectionsHandler
    {
        return new PollDueConnectionsHandler($this->connections(), $bus, $this->service(ClockInterface::class));
    }

    private function connection(string $name): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus '.$name),
            $name,
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->connections()->save($connection);

        return $connection;
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function connections(): SmartHomeConnectionRepository
    {
        return $this->service(SmartHomeConnectionRepository::class);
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
