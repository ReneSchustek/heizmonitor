<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\ControlCommandRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ControlExecutor;
use App\Service\DeviceDiscovery;
use App\Service\HeatingControlService;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Der Blick auf die Steuerung von der Konsole.
 *
 * Sie ist der Weg, nach einer nächtlichen Aktion nachzusehen, was aus ihr geworden ist —
 * einschließlich der Befehle, die es nicht wurden.
 */
final class ControlStatusCommandTest extends KernelTestCase
{
    use CreatesStructure;

    public function testItShowsAPlannedAction(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->service(HeatingControlService::class)->setTargetTemperature($device, 19.5, 'Von Hand');

        $tester = $this->runStatus([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Solltemperatur setzen', $tester->getDisplay());
        self::assertStringContainsString('Von Hand', $tester->getDisplay());
        self::assertStringContainsString('Wartet', $tester->getDisplay());
    }

    public function testItShowsTheOutcomeOfAnExecutedAction(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->service(HeatingControlService::class)->setTargetTemperature($device, 19.5, 'Von Hand');
        $this->service(ControlExecutor::class)->execute($this->service(ControlCommandRepository::class)->findAll()[0]);

        $tester = $this->runStatus([]);

        self::assertStringContainsString('Vollständig ausgeführt', $tester->getDisplay());
        self::assertStringContainsString('Ausgeführt', $tester->getDisplay());
    }

    public function testASingleActionCanBeChosen(): void
    {
        self::bootKernel();
        $device = $this->device();
        $result = $this->service(HeatingControlService::class)->setTargetTemperature($device, 19.5, 'Von Hand');

        $tester = $this->runStatus(['--group' => (int) $result->group?->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Solltemperatur setzen', $tester->getDisplay());
    }

    public function testAnUnknownActionIsRefused(): void
    {
        self::bootKernel();

        $tester = $this->runStatus(['--group' => 999_999]);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('gibt es nicht', $tester->getDisplay());
    }

    public function testWithoutAnObjectThereIsNothingToShow(): void
    {
        self::bootKernel();

        $tester = $this->runStatus([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
    }

    public function testAnObjectWithoutActionsSaysSo(): void
    {
        self::bootKernel();
        $this->createProperty('Haus');

        self::assertStringContainsString('Keine Steueraktion', $this->runStatus([])->getDisplay());
    }

    /**
     * @param array<string, int> $input
     */
    private function runStatus(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:control:status'));
        $tester->execute($input);

        return $tester;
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
