<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\ScheduleEntry;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\DayPattern;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Port\Exception\NotReachableException;
use App\Repository\ControlCommandRepository;
use App\Repository\HeatingScheduleRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ControlExecutor;
use App\Service\CurrentTargets;
use App\Service\DeviceDiscovery;
use App\Service\HeatingControlService;
use App\Service\SchedulePlan;
use App\Service\ScheduleRunner;
use App\Service\SettingService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Der Lauf, der fällige Umschaltpunkte ausführt.
 *
 * Ab hier verstellt ein Zeitplan die Wohnung, ohne dass jemand davorsteht. Geprüft wird
 * deshalb vor allem, was nicht geschieht: kein rückwirkendes Schalten beim ersten Lauf,
 * kein Nachholen aus einer anderen Tageszeit, kein Schalten eines angehaltenen Plans.
 */
final class ScheduleRunnerTest extends KernelTestCase
{
    use CreatesStructure;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    public function testTheFirstRunOnlyRemembersWhereItStarted(): void
    {
        self::bootKernel();
        $device = $this->device();
        $schedule = $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0]);

        $switched = $this->runner('2026-03-02 12:00:00')->run();

        // Ein frisch angelegter Plan soll die Wohnung nicht rückwirkend verstellen.
        self::assertSame(0, $switched);
        self::assertNotNull($schedule->getLastAppliedAt());
        self::assertSame([], $this->commands()->findAll());
    }

    public function testADuePointIsSwitchedThroughTheControlService(): void
    {
        self::bootKernel();
        $device = $this->device();
        $schedule = $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.5]);

        $this->runner('2026-03-02 05:50:00')->run();
        $switched = $this->runner('2026-03-02 06:01:00')->run();

        self::assertSame(1, $switched);

        $commands = $this->commands()->findAll();
        self::assertCount(1, $commands);
        self::assertSame(['celsius' => 21.5], $commands[0]->getParameters());

        // Erkennbar als „durch Zeitplan" und nicht als Benutzeraktion.
        $group = $commands[0]->getGroup();
        self::assertNull($group->getActor());
        self::assertStringContainsString('Zeitplan', $group->getReason());
        self::assertStringContainsString($schedule->getName(), $group->getReason());
    }

    public function testOnlyTheLastDuePointIsSet(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0, '08:00' => 19.0, '10:00' => 22.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        $this->runner('2026-03-02 10:05:00')->run();

        // Wer alle drei Umschaltungen nachholte, verstellte die Wohnung dreimal in einer
        // Sekunde. Gültig ist der letzte.
        $commands = $this->commands()->findAll();
        self::assertCount(1, $commands);
        self::assertSame(['celsius' => 22.0], $commands[0]->getParameters());
    }

    public function testAShortlyMissedPointIsCaughtUp(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        // Zwanzig Minuten Ausfall: Innerhalb der eingestellten halben Stunde.
        $switched = $this->runner('2026-03-02 06:20:00')->run();

        self::assertSame(1, $switched);
        self::assertCount(1, $this->commands()->findAll());
    }

    public function testALongPastPointIsDiscardedAndLogged(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        $switched = $this->runner('2026-03-02 12:00:00')->run();

        // Sechs Stunden alt: Er kommt aus einer anderen Tageszeit.
        self::assertSame(0, $switched);
        self::assertSame([], $this->commands()->findAll());
        self::assertStringContainsString('verworfen', $this->logger->everythingWritten());
    }

    public function testAPausedScheduleDoesNotSwitchAndKeepsEverything(): void
    {
        self::bootKernel();
        $device = $this->device();
        $schedule = $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        $schedule->setActive(false);
        $this->schedules()->save($schedule);

        self::assertSame(0, $this->runner('2026-03-02 06:01:00')->run());
        self::assertSame([], $this->commands()->findAll());
        // Anhalten ist kein Löschen.
        self::assertCount(1, $schedule->getEntries());
    }

    public function testOnlyTheMostSpecificScheduleReachesTheDevice(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();

        $this->schedule($property, ['06:00' => 21.0], 'Objekt');
        $forDevice = $this->schedule($property, ['06:00' => 18.0], 'Gerät');
        $forDevice->setDevice($device);
        $this->schedules()->save($forDevice);

        $this->runner('2026-03-02 05:00:00')->run();
        $this->runner('2026-03-02 06:01:00')->run();

        // Beide Pläne sind fällig, geschaltet wird nur der speziellere.
        $commands = $this->commands()->findAll();
        self::assertCount(1, $commands);
        self::assertSame(['celsius' => 18.0], $commands[0]->getParameters());
    }

    public function testAValueSetFromElsewhereIsNoticedAndNamed(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0, '08:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        $this->runner('2026-03-02 06:01:00')->run();
        $this->executePending();

        // Jemand anderes stellt das Gerät um — in aller Regel ein Wochenprogramm in der
        // Anlage selbst.
        $this->setTarget($device, 16.0);

        $this->runner('2026-03-02 08:01:00')->run();

        $schedule = $this->schedules()->findAll()[0];
        self::assertNotNull($schedule->getCollisionNoticedAt());
        self::assertStringContainsString('überschrieben', $this->logger->everythingWritten());
    }

    public function testAMatchingValueIsNoCollision(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0, '08:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        $this->runner('2026-03-02 06:01:00')->run();
        $this->executePending();

        $this->runner('2026-03-02 08:01:00')->run();

        // Der Wert steht, wo er stehen soll: Ein Hinweis wäre hier ein Fehlalarm.
        self::assertNull($this->schedules()->findAll()[0]->getCollisionNoticedAt());
        self::assertSame('', $this->logger->everythingWritten());
    }

    public function testAnUnreachableDeviceRaisesNoFalseAlarm(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0, '08:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        $this->runner('2026-03-02 06:01:00')->run();
        $this->executePending();

        $this->service(FakeSmartHomeProvider::class)->failWith(new NotReachableException('Anlage antwortet nicht'));
        $this->runner('2026-03-02 08:01:00')->run();

        // Ohne gelesenen Wert gibt es nichts zu vergleichen — und nichts zu behaupten.
        self::assertNull($this->schedules()->findAll()[0]->getCollisionNoticedAt());
    }

    public function testASwitchToAnotherValueIsNoCollision(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0, '08:00' => 19.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        $this->runner('2026-03-02 06:01:00')->run();
        $this->executePending();

        // Am Gerät stehen 21 Grad, der Plan schaltet gerade auf 19. Verglichen wird gegen
        // das, was der Plan zuletzt gesetzt hat — sonst meldete jede Umschaltung auf
        // einen anderen Wert eine Kollision, die es nicht gibt.
        $this->runner('2026-03-02 08:01:00')->run();

        self::assertNull($this->schedules()->findAll()[0]->getCollisionNoticedAt());
    }

    public function testTheFirstSwitchComparesWithNothing(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        // Am Gerät steht der Ausgangswert der Attrappe. Was vorher dort stand, hat dieser
        // Plan nicht gesetzt — es gibt nichts zu vergleichen.
        $this->runner('2026-03-02 06:01:00')->run();

        self::assertNull($this->schedules()->findAll()[0]->getCollisionNoticedAt());
    }

    public function testADeviceTheInstallationNoLongerReportsIsNotJudged(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0, '08:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();
        $this->runner('2026-03-02 06:01:00')->run();
        $this->executePending();

        // Die Anlage meldet das Gerät nicht mehr: Ohne gelesenen Wert wird nichts behauptet.
        $this->service(FakeSmartHomeProvider::class)->useLandscape([]);
        $this->runner('2026-03-02 08:01:00')->run();

        self::assertNull($this->schedules()->findAll()[0]->getCollisionNoticedAt());
    }

    public function testARunWithoutADuePointDoesNothing(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->schedule($device->getConnection()->getProperty(), ['06:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();

        self::assertSame(0, $this->runner('2026-03-02 05:30:00')->run());
        self::assertSame([], $this->commands()->findAll());
    }

    public function testWithoutADeviceNothingIsSwitched(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $this->schedule($property, ['06:00' => 21.0]);

        $this->runner('2026-03-02 05:00:00')->run();

        self::assertSame(0, $this->runner('2026-03-02 06:01:00')->run());
    }

    /**
     * Derselbe Lauf, aber zu einem bestimmten Zeitpunkt gesehen.
     */
    private function runner(string $moment): ScheduleRunner
    {
        return new ScheduleRunner(
            $this->schedules(),
            $this->service(SmartHomeDeviceRepository::class),
            $this->service(SchedulePlan::class),
            $this->service(HeatingControlService::class),
            $this->service(CurrentTargets::class),
            $this->service(SettingService::class),
            new MockClock(new \DateTimeImmutable($moment, new \DateTimeZone('Europe/Berlin'))),
            $this->logger,
        );
    }

    /**
     * @param array<string, float> $points Uhrzeit auf Sollwert
     */
    private function schedule(Property $property, array $points, string $name = 'Plan'): HeatingSchedule
    {
        $schedule = new HeatingSchedule($property, $name);

        foreach ($points as $time => $celsius) {
            $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, $time, $celsius));
        }

        $this->schedules()->save($schedule);

        return $schedule;
    }

    private function executePending(): void
    {
        foreach ($this->commands()->findAll() as $command) {
            $this->service(ControlExecutor::class)->execute($command);
        }
    }

    private function setTarget(SmartHomeDevice $device, float $celsius): void
    {
        $this->service(FakeSmartHomeProvider::class)->execute(
            new ControlAction($device->getExternalId(), Capability::TemperatureWrite, $celsius, 'Von anderer Seite'),
        );
    }

    private function schedules(): HeatingScheduleRepository
    {
        return $this->service(HeatingScheduleRepository::class);
    }

    private function commands(): ControlCommandRepository
    {
        return $this->service(ControlCommandRepository::class);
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
