<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Message\ScanAnomalies;
use App\MessageHandler\ScanAnomaliesHandler;
use App\Repository\AnomalyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Der Prüflauf von Hand und als Auftrag.
 *
 * Wer nicht bis zur Nacht warten will, stößt ihn an. Nach dem Übernehmen einer
 * Abrechnung ist das der Normalfall: Die Regeln, die daran hängen, laufen sonst erst um
 * fünf.
 *
 * Ohne Objekt sagt der Lauf das, statt zu scheitern. Ein Fehlschlag in einem Zeitplan
 * meldet sich nicht von selbst.
 */
final class AnomalyScanCommandTest extends KernelTestCase
{
    use CreatesStructure;

    public function testWithoutAPropertyTheRunSaysSoInsteadOfFailing(): void
    {
        self::bootKernel();

        $tester = $this->scan();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
    }

    public function testAnUnreachableDeviceIsFoundByHand(): void
    {
        self::bootKernel();
        $this->prepared();

        $tester = $this->scan();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Eine Auffälligkeit neu erkannt', $tester->getDisplay());
        self::assertSame(1, $this->anomalies()->count([]));
    }

    public function testTheLiveRunChecksTheSameKind(): void
    {
        self::bootKernel();
        $this->prepared();

        $tester = $this->scan(['--live' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(1, $this->anomalies()->count([]));
    }

    public function testTheScheduledRunFindsItToo(): void
    {
        self::bootKernel();
        $this->prepared();

        $this->service(ScanAnomaliesHandler::class)(new ScanAnomalies());

        self::assertSame(1, $this->anomalies()->count([]));
    }

    public function testASecondScheduledRunWritesNothingNew(): void
    {
        self::bootKernel();
        $this->prepared();

        $handler = $this->service(ScanAnomaliesHandler::class);
        $handler(new ScanAnomalies());
        $handler(new ScanAnomalies());

        self::assertSame(1, $this->anomalies()->count([]));
    }

    /**
     * Ein Objekt mit einem Gerät, das sich seit Stunden nicht gemeldet hat.
     */
    private function prepared(): void
    {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $room = $this->createRoom($unit, 'Bad');

        $connection = new SmartHomeConnection($property, 'Anlage', 'fake', 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = new SmartHomeDevice($connection, 'ext-1', 'Thermostat Bad');
        $device->setRoom($room);
        $device->reportedAt($this->service(ClockInterface::class)->now()->modify('-3 hours'));
        $this->service(SmartHomeDeviceRepository::class)->save($device);
    }

    /**
     * @param array<string, bool|string> $input
     */
    private function scan(array $input = []): CommandTester
    {
        // Der bereits gestartete Kern und kein zweiter: Ein Neustart mitten im Lauf verwürfe
        // alles, was die Prüfung vorher angelegt hat.
        $kernel = self::$kernel;
        \assert($kernel instanceof KernelInterface);

        $tester = new CommandTester((new Application($kernel))->find('app:anomaly:scan'));
        $tester->execute($input);

        return $tester;
    }

    private function anomalies(): AnomalyRepository
    {
        return $this->service(AnomalyRepository::class);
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
