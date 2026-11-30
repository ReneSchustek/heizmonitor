<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\SmartHomeConnection;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Exception\NotReachableException;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Die Abfrage von Hand.
 *
 * Sie ist der Weg für den ersten Lauf und für die Fehlersuche — und sie meldet einen
 * Teilfehler als Teilfehler.
 */
final class PollCommandTest extends KernelTestCase
{
    use CreatesStructure;

    public function testItPollsAndNamesWhatItWrote(): void
    {
        self::bootKernel();
        $connection = $this->prepared();

        $tester = $this->poll(['--connection' => (int) $connection->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Werte von', $tester->getDisplay());
        self::assertNotSame([], $this->service(MeasurementRepository::class)->findAll());
    }

    public function testAFailedConnectionIsReportedAsSuch(): void
    {
        self::bootKernel();
        $connection = $this->prepared();
        $this->service(FakeSmartHomeProvider::class)->failWith(new NotReachableException('Kein Weg dorthin.'));

        $tester = $this->poll(['--connection' => (int) $connection->getId()]);

        // Kein pauschales „fertig": Die Zahl der gescheiterten Verbindungen steht dabei.
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('1 von 1', $tester->getDisplay());
    }

    public function testAnUnknownConnectionIsSaidToBeNone(): void
    {
        self::bootKernel();

        $tester = $this->poll(['--connection' => 999_999]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('fällig', $tester->getDisplay());
    }

    /**
     * @param array<string, int|bool> $input
     */
    private function poll(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:poll'));
        $tester->execute($input);

        return $tester;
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
