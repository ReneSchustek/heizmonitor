<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Automation;
use App\Entity\AutomationAction;
use App\Entity\Measurement;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\AutomationActionKind;
use App\Enum\AutomationTriggerKind;
use App\Enum\Capability;
use App\Enum\MeasurementMetric;
use App\Message\RunAutomations;
use App\MessageHandler\RunAutomationsHandler;
use App\Repository\AutomationRepository;
use App\Repository\AutomationRunRepository;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\TemperatureRange;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Der Automationslauf von Hand und im Takt.
 *
 * Was dabei geschieht, geschieht wirklich. Für den Blick ohne Eingriff gibt es den
 * Probelauf; dieser Befehl ist für die Fehlersuche, wenn jemand nicht auf den nächsten Takt
 * warten will.
 */
final class AutomationRunCommandTest extends KernelTestCase
{
    use CreatesStructure;

    public function testWithoutAPropertyTheRunSaysSoInsteadOfFailing(): void
    {
        self::bootKernel();

        $tester = $this->execute();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
    }

    public function testATriggeringAutomationIsExecutedByHand(): void
    {
        self::bootKernel();
        $automation = $this->prepared();

        $tester = $this->execute();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Eine Automation hat ausgeführt', $tester->getDisplay());
        self::assertCount(1, $this->service(AutomationRunRepository::class)->findForAutomation($automation));
    }

    public function testTheScheduledRunDoesTheSame(): void
    {
        self::bootKernel();
        $automation = $this->prepared();

        $this->service(RunAutomationsHandler::class)(new RunAutomations());

        self::assertCount(1, $this->service(AutomationRunRepository::class)->findForAutomation($automation));
    }

    /**
     * Ein Objekt mit einem kalten Raum und einer Automation, die darauf reagiert.
     */
    private function prepared(): Automation
    {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $room = $this->createRoom($unit, 'Bad');

        $connection = new SmartHomeConnection($property, 'Anlage', 'fake', 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = new SmartHomeDevice($connection, 'ext-1', 'Thermostat Bad');
        $device->setRoom($room);
        $device->addCapability(Capability::TemperatureWrite);
        $device->setTargetRange(new TemperatureRange(8.0, 28.0, 0.5));
        $device->reportedAt($this->now());
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        $this->service(MeasurementRepository::class)->saveAll([new Measurement(
            $device,
            $this->now()->modify('-1 minute'),
            MeasurementMetric::Temperature,
            18.0,
        )]);

        $automation = new Automation($property, 'Aufheizen', AutomationTriggerKind::TemperatureBelow);
        $automation->setTriggerRoom($room);
        $automation->setTriggerValue(20.0);

        $action = new AutomationAction(AutomationActionKind::SetTarget);
        $action->setRoom($room);
        $action->setValue(22.0);
        $automation->addAction($action);
        $this->service(AutomationRepository::class)->save($automation);

        return $automation;
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function execute(): CommandTester
    {
        // Der bereits gestartete Kern und kein zweiter: Ein Neustart mitten im Lauf verwürfe
        // alles, was die Prüfung vorher angelegt hat.
        $kernel = self::$kernel;
        \assert($kernel instanceof KernelInterface);

        $tester = new CommandTester((new Application($kernel))->find('app:automation:run'));
        $tester->execute([]);

        return $tester;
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
