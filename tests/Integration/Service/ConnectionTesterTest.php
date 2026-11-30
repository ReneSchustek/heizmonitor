<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\SmartHomeConnection;
use App\Enum\ConnectionState;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Exception\AuthenticationFailedException;
use App\Port\Exception\TimeoutException;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ConnectionRetry;
use App\Service\ConnectionTester;
use App\Service\ProviderRegistry;
use App\Service\SettingService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Die Prüfung einer Verbindung und was sie an ihr festhält.
 *
 * Geprüft wird gegen die Attrappe: Sie lässt sich zu jedem Fehler überreden, den eine
 * echte Anlage machen kann, und braucht dafür kein Gerät im Netz.
 */
final class ConnectionTesterTest extends KernelTestCase
{
    use CreatesStructure;

    private RecordingLogger $logger;

    public function testAWorkingConnectionCountsAsInOrder(): void
    {
        self::bootKernel();
        $connection = $this->connection();

        $check = $this->tester()->test($connection);

        self::assertTrue($check->successful);
        self::assertSame(ConnectionState::Ok, $connection->getState());
        self::assertNotNull($connection->getLastSuccessAt());
        self::assertNull($connection->getLastError());
    }

    public function testAFailureIsCountedButDoesNotStopTheConnectionAtOnce(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->provider()->failWith(new AuthenticationFailedException('Abgelehnt.'));

        $this->tester()->test($connection);

        self::assertSame(1, $connection->getConsecutiveFailures());
        self::assertSame(ConnectionState::Untested, $connection->getState());
    }

    public function testAfterTheSetNumberOfFailuresTheConnectionIsConsideredDisturbed(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->settings()->set('connection.failure_limit', '2', null);
        $this->provider()->failWith(new AuthenticationFailedException('Abgelehnt.'));

        $tester = $this->tester();
        $tester->test($connection);
        $tester->test($connection);

        // Eine gestörte Verbindung wird nicht weiter abgefragt: Sonst liefe die Anwendung
        // stundenlang gegen eine ausgeschaltete Anlage.
        self::assertSame(ConnectionState::Error, $connection->getState());
        self::assertFalse($connection->shouldBePolled());
    }

    public function testASuccessAfterFailuresClearsTheCount(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->provider()->failWith(new AuthenticationFailedException('Abgelehnt.'));

        $tester = $this->tester();
        $tester->test($connection);

        $this->provider()->failWith(null);
        $tester->test($connection);

        self::assertSame(0, $connection->getConsecutiveFailures());
        self::assertSame(ConnectionState::Ok, $connection->getState());
    }

    public function testARepeatableFailureIsTriedAgain(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->settings()->set('connection.retries', '2', null);
        $this->settings()->set('connection.retry_delay', '1', null);
        $this->provider()->failWith(new TimeoutException('Zu langsam.'));

        $this->tester()->test($connection);

        // Drei Anläufe, aber ein Fehlschlag: Der Zähler steht für den Zugriff, nicht für
        // die Versuche darin.
        self::assertSame(1, $connection->getConsecutiveFailures());
    }

    public function testNoLogEntryCarriesCredentials(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->provider()->failWith(new AuthenticationFailedException('Abgelehnt.'));

        $this->tester()->test($connection);

        $written = $this->logger->everythingWritten();

        self::assertNotSame('', $written, 'Ein Fehlschlag gehört ins Protokoll.');
        self::assertStringNotContainsString('geheim', $written);
        self::assertStringNotContainsString('monitor', $written);
    }

    public function testTheResultIsStoredAndSurvivesAReload(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->tester()->test($connection);

        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->service(SmartHomeConnectionRepository::class)->find($connection->getId());

        self::assertInstanceOf(SmartHomeConnection::class, $reloaded);
        self::assertSame(ConnectionState::Ok, $reloaded->getState());
    }

    private function connection(): SmartHomeConnection
    {
        $property = $this->createProperty('Seeweg 4');

        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $connection->setUsername('monitor');
        $connection->setPassword('geheim');

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function tester(): ConnectionTester
    {
        $this->logger = new RecordingLogger();

        return new ConnectionTester(
            $this->service(ProviderRegistry::class),
            // Eine Uhr, die nicht wirklich wartet: Der Abstand zwischen zwei Versuchen
            // wird an anderer Stelle geprüft und soll den Testlauf nicht aufhalten.
            new ConnectionRetry(new MockClock()),
            $this->settings(),
            $this->service(SmartHomeConnectionRepository::class),
            $this->logger,
        );
    }

    private function provider(): FakeSmartHomeProvider
    {
        return $this->service(FakeSmartHomeProvider::class);
    }

    private function settings(): SettingService
    {
        return $this->service(SettingService::class);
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
