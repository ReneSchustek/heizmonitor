<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\ScheduleEntry;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Enum\Capability;
use App\Enum\DayPattern;
use App\Enum\OverrideKind;
use App\Enum\OverrideState;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Port\Exception\NotReachableException;
use App\Repository\ControlCommandRepository;
use App\Repository\HeatingScheduleRepository;
use App\Repository\OverrideDeviceRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Repository\TemporaryOverrideRepository;
use App\Service\ControlExecutor;
use App\Service\ControlPlanner;
use App\Service\CurrentTargets;
use App\Service\DeviceDiscovery;
use App\Service\HeatingControlService;
use App\Service\OverrideHold;
use App\Service\OverrideRunner;
use App\Service\OverrideVacation;
use App\Service\PreviousState;
use App\Service\SettingService;
use App\Service\SuspendedSchedules;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Beginn und Ende einer Auszeit.
 *
 * Der heikle Teil ist die Wiederherstellung. Eine Absenkung, die niemand beendet, heizt
 * die Wohnung wochenlang nicht. Geprüft wird deshalb vor allem, was geschieht, wenn sie
 * nicht auf Anhieb gelingt — und was nicht geschieht, wenn kein gesicherter Vorzustand
 * vorliegt.
 */
final class OverrideRunnerTest extends KernelTestCase
{
    use CreatesStructure;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    public function testAVacationSetsTheValueAndRestoresItAtTheEnd(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();

        self::assertSame(OverrideState::Active, $override->getState());
        $this->executePending();
        self::assertEqualsWithDelta(16.0, $this->currentTarget($device), 0.001);

        // Das Ende ist erreicht: Der Vorzustand wird gesetzt.
        $this->runner('2026-03-09 10:01:00')->run();
        $this->executePending();
        $this->runner('2026-03-09 11:00:00')->run();

        self::assertSame(OverrideState::Completed, $override->getState());
        self::assertEqualsWithDelta(21.0, $this->currentTarget($device), 0.001);
        self::assertNotNull($override->getRestoredBy());
        self::assertSame($override->getAppliedBy(), $override->getRestoredBy()->getRestores());
    }

    public function testAVacationSuspendsSchedulesAndLetsThemRunAgain(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $schedule = $this->schedule($property);
        $override = $this->vacation($property, 16.0);

        $this->runner('2026-03-02 10:00:00')->run();

        // Sonst schaltet der Wochenplan die Wohnung mitten im Urlaub wieder auf 21 Grad.
        self::assertFalse($schedule->isActive());
        self::assertCount(1, $override->getSuspendedSchedules());

        $this->executePending();
        $this->runner('2026-03-09 10:01:00')->run();
        $this->executePending();
        $this->runner('2026-03-09 11:00:00')->run();

        self::assertTrue($schedule->isActive());
    }

    public function testATemporaryChangeLetsSchedulesRun(): void
    {
        self::bootKernel();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $schedule = $this->schedule($property);
        $this->temporary($property, 1.5);

        $this->runner('2026-03-02 10:00:00')->run();

        // Eine kurze Änderung soll den Tagesablauf nicht anhalten.
        self::assertTrue($schedule->isActive());
    }

    public function testARelativeChangeStartsFromTheCurrentValue(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 19.0);
        $this->temporary($device->getConnection()->getProperty(), 1.5);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();

        self::assertEqualsWithDelta(20.5, $this->currentTarget($device), 0.001);
    }

    public function testAScheduledStartIsNotBroughtForward(): void
    {
        self::bootKernel();
        $device = $this->device();
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        // Der Beginn liegt noch vor uns: Es wird nichts gesetzt.
        self::assertSame(0, $this->runner('2026-03-01 10:00:00')->run());
        self::assertSame(OverrideState::Planned, $override->getState());
        self::assertSame([], $this->commands()->findAll());
    }

    public function testAnEndBeforeTheCommandsRanWaitsForThem(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);
        $this->runner('2026-03-02 10:00:00')->run();

        $ended = $this->runner('2026-03-09 10:01:00')->finish($override, $this->moment('2026-03-09 10:01:00'));

        self::assertFalse($ended);
        self::assertCount(1, $this->overrides()->findDueToEnd($this->moment('2026-03-09 10:01:00')));

        $this->executePending();

        self::assertTrue($this->runner('2026-03-09 10:02:00')->finish($override, $this->moment('2026-03-09 10:02:00')));
    }

    public function testARestartDoesNotLoseTheRestore(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();

        // Der Lauf, der die Wiederherstellung findet, kennt die Auszeit nur aus der
        // Datenbank — ein Neustart verliert sie damit nicht.
        $found = $this->overrides()->findDueToEnd($this->moment('2026-03-09 10:01:00'));

        self::assertCount(1, $found);
        self::assertSame($override->getId(), $found[0]->getId());
    }

    public function testADeviceWithoutASecuredPreviousStateIsLeftAloneAndNamed(): void
    {
        self::bootKernel();
        $device = $this->device();
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        // Gescheitert: Damit hat kein Befehl einen gesicherten Vorzustand.
        $applied = $override->getAppliedBy();
        self::assertNotNull($applied);

        foreach ($applied->getCommands() as $command) {
            $command->failed('control.problem.interrupted', $this->moment('2026-03-02 10:01:00'));
        }

        $this->runner('2026-03-09 10:01:00')->run();

        self::assertSame(OverrideState::Completed, $override->getState());
        self::assertTrue($override->hasOpenNotice());
        self::assertSame('override.notice.nothing_restorable', $override->getNotice());
        // Auf einen geratenen Wert zurückzustellen wäre schlimmer als gar nicht.
        self::assertCount(1, $this->commands()->findAll());
    }

    public function testAFailedRestoreIsRepeatedAndThenReported(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();

        $this->runner('2026-03-09 10:01:00')->run();
        self::assertSame(OverrideState::Restoring, $override->getState());

        // Die Anlage antwortet nicht mehr: Der Befehl scheitert, und es wird nachgefasst.
        $this->failPending();

        // Fünf Versuche sind eingestellt; jeder Lauf liegt weit hinter dem nächsten
        // fälligen Zeitpunkt, damit die wachsende Wartezeit den Test nicht bremst.
        foreach (['11:00:00', '12:00:00', '13:00:00', '14:00:00', '15:00:00', '16:00:00'] as $moment) {
            $this->runner('2026-03-09 '.$moment)->run();
            $this->failPending();
        }

        self::assertSame(OverrideState::Failed, $override->getState());
        self::assertSame('override.notice.restore_failed', $override->getNotice());
        self::assertTrue($override->hasOpenNotice());
        self::assertStringContainsString('nicht beendet', $this->logger->everythingWritten());
    }

    public function testAFailedRestoreIsSentAgainAndThenSucceeds(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();
        $this->runner('2026-03-09 10:01:00')->run();
        $this->failPending();

        // Abwarten allein stellte nichts zurück: Der nächste Lauf sendet erneut.
        $this->runner('2026-03-09 11:00:00')->run();
        $this->executePending();
        $this->runner('2026-03-09 12:00:00')->run();

        self::assertSame(OverrideState::Completed, $override->getState());
        self::assertEqualsWithDelta(21.0, $this->currentTarget($device), 0.001);
    }

    public function testARunningOverrideHoldsItsValueAgainstTheSystemSchedule(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();

        // Der eigene Zeitplan der Anlage schaltet auf Komfort zurück.
        $this->setTarget($device, 21.0);

        // Vor Ablauf des Abstands wird nicht nachgesehen.
        $this->runner('2026-03-02 10:05:00')->run();
        $this->executePending();
        self::assertEqualsWithDelta(21.0, $this->currentTarget($device), 0.001);

        $this->runner('2026-03-02 10:10:00')->run();
        $this->executePending();

        self::assertEqualsWithDelta(16.0, $this->currentTarget($device), 0.001);
        self::assertStringContainsString('nachgesetzt', $this->logger->everythingWritten());
    }

    public function testAHeldValueIsLeftAloneWhileItStillStands(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();
        $before = \count($this->commands()->findAll());

        $this->runner('2026-03-02 10:10:00')->run();

        // Steht der Wert noch, entsteht kein Befehl — sonst schriebe jede Gegenprobe den
        // Verlauf voll.
        self::assertCount($before, $this->commands()->findAll());
    }

    public function testAVacationIsEnteredInTheSystemAndWithdrawnAfterwards(): void
    {
        self::bootKernel();
        $device = $this->vacationCapableDevice();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);
        $provider = $this->service(FakeSmartHomeProvider::class);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();

        self::assertNotNull($override->getVacationBy());
        self::assertSame(['2026-03-02T09:00:00+01:00/2026-03-09T10:00:00+01:00'], $provider->vacationsOf('fake-9'));

        $this->runner('2026-03-09 10:01:00')->run();
        $this->executePending();
        $this->runner('2026-03-09 11:00:00')->run();

        // Ein Zeitraum ohne Jahr kehrte jedes Jahr wieder: Er ist ausgetragen.
        self::assertSame([], $provider->vacationsOf('fake-9'));
        self::assertNotNull($override->getVacationWithdrawnBy());
        self::assertSame(OverrideState::Completed, $override->getState());
    }

    public function testATemporaryChangeEntersNoVacation(): void
    {
        self::bootKernel();
        $device = $this->vacationCapableDevice();
        $this->setTarget($device, 21.0);
        $override = $this->temporary($device->getConnection()->getProperty(), -2.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();

        self::assertNull($override->getVacationBy());
        self::assertSame([], $this->service(FakeSmartHomeProvider::class)->vacationsOf('fake-9'));
    }

    public function testARestoreStillOnItsWayIsCheckedAgain(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();
        $this->runner('2026-03-09 10:01:00')->run();

        // Der Befehl steht noch in der Warteschlange: Es wird nichts behauptet, sondern
        // später erneut nachgesehen.
        $this->runner('2026-03-09 11:00:00')->run();

        self::assertSame(OverrideState::Restoring, $override->getState());
        self::assertNotNull($override->getNextAttemptAt());
    }

    public function testADeviceThatCannotBeSetIsNamed(): void
    {
        self::bootKernel();
        $device = $this->device();
        $second = $this->secondDevice($device);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        // Abgeschaltet: Es bleibt außen vor — und das steht im Hinweis.
        $second->setActive(false);
        $this->service(SmartHomeDeviceRepository::class)->save($second);

        $this->runner('2026-03-02 10:00:00')->run();

        self::assertSame(OverrideState::Active, $override->getState());
        self::assertSame('override.notice.devices_left_out', $override->getNotice());
    }

    public function testADeviceThatNeverTakesAValueIsNoGap(): void
    {
        self::bootKernel();
        $device = $this->device();
        // Die Steckdose im selben Raum nimmt keine Temperatur an. Das ist kein Teilfehler,
        // und einen Vorzustand gibt es für sie auch nicht.
        $socket = $this->service(DeviceDiscovery::class)->adopt($device->getConnection(), ['fake-4' => null])[0];
        $socket->setRoom($device->getRoom());
        $this->service(SmartHomeDeviceRepository::class)->save($socket);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();

        self::assertSame(OverrideState::Active, $override->getState());
        self::assertNull($override->getNotice());
        self::assertCount(1, $override->getAffected());
    }

    public function testOnlyTheSecuredDevicesAreRestored(): void
    {
        self::bootKernel();
        $device = $this->device();
        $second = $this->secondDevice($device);
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();

        // Zwischen Auftrag und Ausführung abgeschaltet: Der Befehl wird zurückgezogen, und
        // damit gibt es für dieses Gerät keinen gesicherten Vorzustand.
        $second->setActive(false);
        $this->service(SmartHomeDeviceRepository::class)->save($second);
        $this->executePending();

        $this->runner('2026-03-09 10:01:00')->run();

        self::assertSame('override.notice.partly_restorable', $override->getNotice());
        self::assertSame(OverrideState::Restoring, $override->getState());
    }

    public function testAnOverrideWhoseActionIsGoneIsSimplyClosed(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();

        // Wird die Aktion gelöscht, fällt der Verweis dank SET NULL auf null; ohne Vorzustand
        // gibt es nichts zurückzustellen.
        self::assertNotNull($override->getAppliedBy());

        $manager = $this->service(EntityManagerInterface::class);
        $manager->getConnection()->executeStatement(
            'UPDATE app_temporary_override SET applied_by_id = NULL WHERE id = :id',
            ['id' => $override->getId()],
        );
        $manager->refresh($override);

        $this->runner('2026-03-09 10:01:00')->run();

        self::assertSame(OverrideState::Completed, $override->getState());
    }

    public function testARunningDeviationIsFoundAtItsRoom(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $room = $device->getRoom();
        self::assertNotNull($room);

        // Die Auskunft, die am Raum steht: Wer sich über den Sollwert wundert, findet die
        // Erklärung dort.
        $deviations = $this->service(OverrideDeviceRepository::class)->findDeviatingForRoom($room);

        self::assertCount(1, $deviations);
        self::assertSame($override->getId(), $deviations[0]->getOverride()?->getId());
        self::assertSame($device->getId(), $deviations[0]->getDevice()->getId());

        $this->executePending();
        $this->runner('2026-03-09 10:01:00')->run();
        $this->executePending();
        $this->runner('2026-03-09 11:00:00')->run();

        // Beendet: Dann steht am Raum auch nichts mehr.
        self::assertSame([], $this->service(OverrideDeviceRepository::class)->findDeviatingForRoom($room));
    }

    public function testAVacationWithoutADeviceEndsBeforeItBegins(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $override = $this->vacation($property, 16.0);

        $this->runner('2026-03-02 10:00:00')->run();

        // Nichts gesetzt heißt auch: nichts wiederherzustellen — und das steht dabei.
        self::assertSame(OverrideState::Cancelled, $override->getState());
        self::assertSame('override.notice.nothing_applied', $override->getNotice());
    }

    public function testAMissedPeriodSetsNothing(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        // Der Rechner stand den ganzen Zeitraum über still.
        $this->runner('2026-03-10 10:00:00')->run();

        self::assertSame(OverrideState::Cancelled, $override->getState());
        self::assertSame('override.notice.missed', $override->getNotice());
        self::assertSame([], $this->commands()->findAll());
    }

    public function testAnEarlyStopRestoresImmediately(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-02 10:00:00')->run();
        $this->executePending();

        $this->runner('2026-03-03 09:00:00')->stop($override, $this->moment('2026-03-03 09:00:00'));
        $this->executePending();
        $this->runner('2026-03-03 10:00:00')->run();

        self::assertSame(OverrideState::Completed, $override->getState());
        self::assertEqualsWithDelta(21.0, $this->currentTarget($device), 0.001);
    }

    public function testStoppingAPlannedOverrideJustCancelsIt(): void
    {
        self::bootKernel();
        $device = $this->device();
        $override = $this->vacation($device->getConnection()->getProperty(), 16.0);

        $this->runner('2026-03-01 10:00:00')->stop($override, $this->moment('2026-03-01 10:00:00'));

        self::assertSame(OverrideState::Cancelled, $override->getState());
        self::assertSame([], $this->commands()->findAll());
    }

    /**
     * Ein Zeitpunkt in der Zeitzone des Objekts — dieselbe, in der die Auszeit steht.
     */
    private function moment(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, new \DateTimeZone('Europe/Berlin'));
    }

    /**
     * Derselbe Lauf, aber zu einem bestimmten Zeitpunkt gesehen.
     */
    private function runner(string $moment): OverrideRunner
    {
        return new OverrideRunner(
            $this->overrides(),
            $this->service(SuspendedSchedules::class),
            $this->service(ControlPlanner::class),
            $this->service(HeatingControlService::class),
            $this->service(PreviousState::class),
            new OverrideHold(
                $this->service(CurrentTargets::class),
                $this->commands(),
                $this->service(HeatingControlService::class),
                $this->logger,
            ),
            new OverrideVacation($this->service(HeatingControlService::class), $this->logger),
            $this->service(SettingService::class),
            new MockClock($this->moment($moment)),
            $this->logger,
        );
    }

    private function vacation(Property $property, float $celsius): TemporaryOverride
    {
        $override = new TemporaryOverride(
            $property,
            'Winterurlaub',
            OverrideKind::Vacation,
            $this->moment('2026-03-02 09:00:00'),
            $this->moment('2026-03-09 10:00:00'),
        );

        $override->setCelsius($celsius);
        $this->addRooms($override, $property);
        $this->overrides()->save($override);

        return $override;
    }

    private function temporary(Property $property, float $delta): TemporaryOverride
    {
        $override = new TemporaryOverride(
            $property,
            'Kurz wärmer',
            OverrideKind::Temporary,
            $this->moment('2026-03-02 09:00:00'),
            $this->moment('2026-03-02 12:00:00'),
        );

        $override->setDelta($delta);
        $this->addRooms($override, $property);
        $this->overrides()->save($override);

        return $override;
    }

    private function addRooms(TemporaryOverride $override, Property $property): void
    {
        foreach ($this->service(RoomRepository::class)->findActiveFor($property) as $room) {
            $override->addRoom($room);
        }
    }

    /**
     * Ein zweites Thermostat an derselben Anlage, im selben Zimmer.
     */
    private function secondDevice(SmartHomeDevice $first): SmartHomeDevice
    {
        $second = $this->service(DeviceDiscovery::class)->adopt($first->getConnection(), ['fake-2' => null])[0];
        $second->setRoom($first->getRoom());
        $this->service(SmartHomeDeviceRepository::class)->save($second);

        return $second;
    }

    private function schedule(Property $property): HeatingSchedule
    {
        $schedule = new HeatingSchedule($property, 'Werktags');
        $schedule->addEntry(new ScheduleEntry(DayPattern::Daily, '06:00', 21.0));
        $this->service(HeatingScheduleRepository::class)->save($schedule);

        return $schedule;
    }

    private function executePending(): void
    {
        foreach ($this->commands()->findAll() as $command) {
            if (!$command->getState()->isFinished()) {
                $this->service(ControlExecutor::class)->execute($command);
            }
        }
    }

    /**
     * Lässt alle offenen Befehle scheitern — die Anlage antwortet nicht mehr.
     */
    private function failPending(): void
    {
        $provider = $this->service(FakeSmartHomeProvider::class);
        $provider->failWith(new NotReachableException('Anlage antwortet nicht'));

        foreach ($this->commands()->findAll() as $command) {
            if (!$command->getState()->isFinished()) {
                $this->service(ControlExecutor::class)->execute($command);
            }
        }

        $provider->failWith(null);
    }

    private function setTarget(SmartHomeDevice $device, float $celsius): void
    {
        $this->service(FakeSmartHomeProvider::class)->execute(
            new ControlAction($device->getExternalId(), Capability::TemperatureWrite, $celsius, 'Vorbereitung'),
        );
    }

    private function currentTarget(SmartHomeDevice $device): ?float
    {
        foreach ($this->service(FakeSmartHomeProvider::class)->readAll() as $reading) {
            if ($reading->externalId === $device->getExternalId()) {
                $value = $reading->values[Capability::TemperatureTarget->value] ?? null;

                return is_numeric($value) ? (float) $value : null;
            }
        }

        return null;
    }

    private function overrides(): TemporaryOverrideRepository
    {
        return $this->service(TemporaryOverrideRepository::class);
    }

    private function commands(): ControlCommandRepository
    {
        return $this->service(ControlCommandRepository::class);
    }

    private function device(string $externalId = 'fake-1'): SmartHomeDevice
    {
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');
        self::assertInstanceOf(Room::class, $room);

        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
        $device->setRoom($room);
        $this->service(SmartHomeDeviceRepository::class)->save($device);

        return $device;
    }

    /**
     * Ein Thermostat, das auch einen Urlaubszeitraum annimmt.
     */
    private function vacationCapableDevice(): SmartHomeDevice
    {
        $this->service(FakeSmartHomeProvider::class)->useLandscape([[
            'id' => 'fake-9',
            'name' => 'Wohnzimmer',
            'model' => 'Attrappe Thermostat mit Urlaub',
            'base' => 21.0,
            'capabilities' => [
                Capability::TemperatureRead,
                Capability::TemperatureTarget,
                Capability::TemperatureWrite,
                Capability::VacationWrite,
            ],
            'unknown' => [],
        ]]);

        return $this->device('fake-9');
    }
}
