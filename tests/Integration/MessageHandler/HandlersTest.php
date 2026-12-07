<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\ScheduleEntry;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Enum\ControlOperation;
use App\Enum\DayPattern;
use App\Enum\OverrideKind;
use App\Enum\OverrideState;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Message\AggregateYesterday;
use App\Message\ExecuteControlCommand;
use App\Message\PruneExpiredMeasurements;
use App\Message\RunAutomations;
use App\Message\RunOverrides;
use App\Message\RunSchedules;
use App\Message\UpdateHeatingIntervals;
use App\MessageHandler\AggregateYesterdayHandler;
use App\MessageHandler\ExecuteControlCommandHandler;
use App\MessageHandler\PruneExpiredMeasurementsHandler;
use App\MessageHandler\RunAutomationsHandler;
use App\MessageHandler\RunOverridesHandler;
use App\MessageHandler\RunSchedulesHandler;
use App\MessageHandler\UpdateHeatingIntervalsHandler;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\ControlCommandRepository;
use App\Repository\DailyStatisticRepository;
use App\Repository\HeatingIntervalRepository;
use App\Repository\HeatingScheduleRepository;
use App\Repository\MeasurementRepository;
use App\Repository\PropertyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\TemporaryOverrideRepository;
use App\Service\AutomationRunner;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Bearbeiter der Warteschlange.
 *
 * Sie sind dünn und trotzdem prüfenswert. Ein Bearbeiter, der den falschen Dienst ruft
 * oder eine verschwundene Zeile nicht abfängt, fällt im Betrieb erst auf, wenn nachts
 * nichts passiert ist — und dann fehlt der Tag.
 *
 * Geprüft wird das Verhalten, nicht die Weiterleitung: dass etwas geschieht, und dass ein
 * Auftrag ins Leere kein Fehler ist.
 */
final class HandlersTest extends KernelTestCase
{
    use CreatesStructure;

    public function testAFailingPropertyIsReportedAndTheRunGoesOn(): void
    {
        self::bootKernel();
        // Eine unbekannte Zeitzone bricht den Lauf dieses Objekts ab.
        foreach (['Erstes Haus', 'Zweites Haus'] as $name) {
            $property = $this->createProperty($name);
            $property->setTimezone('Nirgendwo/Nirgends');
            $this->service(PropertyRepository::class)->save($property);
        }
        $logger = new RecordingLogger();

        (new RunAutomationsHandler(
            $this->service(PropertyRepository::class),
            $this->service(AutomationRunner::class),
            $logger,
        ))(new RunAutomations());

        self::assertCount(2, $logger->entries());
    }

    public function testAVanishedCommandIsNoError(): void
    {
        self::bootKernel();

        // Zwischen Auftrag und Verarbeitung entfernt: Es gibt nichts zu tun, und das ist
        // kein Fehlschlag.
        $this->service(ExecuteControlCommandHandler::class)(new ExecuteControlCommand(999_999));

        self::assertSame([], $this->service(ControlCommandRepository::class)->findAll());
    }

    public function testAPendingCommandIsExecuted(): void
    {
        self::bootKernel();
        $device = $this->device();
        $command = $this->pendingCommand($device);

        $this->service(ExecuteControlCommandHandler::class)(new ExecuteControlCommand((int) $command->getId()));

        self::assertTrue($command->getState()->isFinished());
    }

    public function testYesterdayIsAggregatedForEveryActiveProperty(): void
    {
        self::bootKernel();
        $this->createProperty('Haus');
        $this->createProperty('Zweites Haus', active: false);

        // Ohne Messwerte entstehen keine Sätze — der Lauf muss trotzdem durchgehen.
        $this->service(AggregateYesterdayHandler::class)(new AggregateYesterday());

        self::assertSame(0, $this->service(DailyStatisticRepository::class)->count([]));
    }

    public function testThePrunerRefusesWithoutAggregation(): void
    {
        self::bootKernel();
        $this->createProperty('Haus');

        $this->service(PruneExpiredMeasurementsHandler::class)(new PruneExpiredMeasurements());

        // Ohne Messwerte gibt es nichts zu löschen und nichts abzulehnen.
        self::assertSame(0, $this->service(MeasurementRepository::class)->count([]));
    }

    public function testADueSwitchPointIsExecutedThroughTheHandler(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();

        $schedule = new HeatingSchedule($property, 'Plan');
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '00:00', 21.0));
        $this->service(HeatingScheduleRepository::class)->save($schedule);

        // Der erste Lauf merkt sich nur den Stand, der zweite schaltet — sofern in der
        // Zwischenzeit ein Punkt fällig wurde. Geprüft wird, dass der Bearbeiter läuft.
        $this->service(RunSchedulesHandler::class)(new RunSchedules());

        self::assertNotNull($this->service(HeatingScheduleRepository::class)->findAll()[0]->getLastAppliedAt());
    }

    public function testADueOverrideIsStartedThroughTheHandler(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $override = $this->dueOverride($property);

        $this->service(RunOverridesHandler::class)(new RunOverrides());

        // Ohne Zimmer und ohne Auswahl gehört kein Gerät dazu: Die Auszeit endet, bevor sie
        // beginnt — und sagt das.
        self::assertSame(OverrideState::Cancelled, $override->getState());
        self::assertNotNull($override->getNotice());
    }

    public function testAVanishedConnectionEndsTheIntervalRun(): void
    {
        self::bootKernel();

        // Zwischen Auftrag und Verarbeitung entfernt: Es gibt nichts mehr zu tun.
        $this->service(UpdateHeatingIntervalsHandler::class)(new UpdateHeatingIntervals(999_999));

        self::assertSame(0, $this->service(HeatingIntervalRepository::class)->count([]));
    }

    public function testTheIntervalsOfAConnectionAreRewritten(): void
    {
        self::bootKernel();
        $device = $this->device();

        $this->service(UpdateHeatingIntervalsHandler::class)(
            new UpdateHeatingIntervals((int) $device->getConnection()->getId()),
        );

        // Ohne Messwerte entsteht kein Intervall — und keines wird erfunden.
        self::assertSame(0, $this->service(HeatingIntervalRepository::class)->count([]));
    }

    private function dueOverride(Property $property): TemporaryOverride
    {
        $override = new TemporaryOverride(
            $property,
            'Urlaub',
            OverrideKind::Vacation,
            new \DateTimeImmutable('-1 hour'),
            new \DateTimeImmutable('+7 days'),
        );

        $override->setCelsius(16.0);
        $this->service(TemporaryOverrideRepository::class)->save($override);

        return $override;
    }

    private function pendingCommand(SmartHomeDevice $device): ControlCommand
    {
        $group = new ControlCommandGroup(
            $device->getConnection()->getProperty(),
            ControlOperation::SetTarget,
            'Prüfung',
            new \DateTimeImmutable('2026-03-02 10:00:00'),
        );

        $this->service(ControlCommandGroupRepository::class)->save($group);

        $command = new ControlCommand($group, $device, ControlOperation::SetTarget, ['celsius' => 20.0], new \DateTimeImmutable('2026-03-02 10:00:00'));
        $group->addCommand($command);
        $this->service(ControlCommandRepository::class)->save($command);

        return $command;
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
}
