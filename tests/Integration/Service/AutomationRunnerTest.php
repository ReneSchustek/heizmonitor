<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Automation;
use App\Entity\AutomationAction;
use App\Entity\AutomationCondition;
use App\Entity\AutomationRun;
use App\Entity\DeviceGroup;
use App\Entity\HeatingProfile;
use App\Entity\Measurement;
use App\Entity\NotificationChannel;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Enum\AutomationActionKind;
use App\Enum\AutomationConditionKind;
use App\Enum\AutomationOutcome;
use App\Enum\AutomationTriggerKind;
use App\Enum\Capability;
use App\Enum\MeasurementMetric;
use App\Enum\NotificationChannelKind;
use App\Enum\OverrideKind;
use App\Enum\OverrideState;
use App\Repository\AutomationRepository;
use App\Repository\AutomationRunRepository;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\DeviceGroupRepository;
use App\Repository\HeatingProfileRepository;
use App\Repository\MeasurementRepository;
use App\Repository\NotificationChannelRepository;
use App\Repository\NotificationRepository;
use App\Repository\PropertyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Repository\TemporaryOverrideRepository;
use App\Service\Automation\TimeTrigger;
use App\Service\AutomationDryRun;
use App\Service\AutomationEvaluator;
use App\Service\AutomationInputFactory;
use App\Service\AutomationRunner;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\TemperatureRange;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Der Lauf einer Automation.
 *
 * Hier greift die Anwendung ohne Bestätigung in eine bewohnte Wohnung ein. Geprüft wird
 * deshalb nicht nur, dass sie schaltet, sondern auch, dass sie es nicht tut: bei laufendem
 * Urlaub, bei erreichter Höchstzahl, bei abgeschalteter Regel.
 *
 * Der Probelauf führt nachweislich nichts aus. Das lässt sich am direktesten prüfen: Man
 * sieht hinterher nach, dass nichts geschah.
 */
final class AutomationRunnerTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    private Room $room;

    private SmartHomeDevice $device;

    public function testATriggeringAutomationSwitchesAndIsLogged(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);

        self::assertSame(1, $this->runner()->run($this->property));

        $runs = $this->runs()->findForAutomation($automation);
        self::assertCount(1, $runs);
        self::assertSame(AutomationOutcome::Executed, $runs[0]->getOutcome());
        self::assertNotNull($runs[0]->getGroup());
        // In der Historie steht sie als Automation und nicht als Handgriff.
        self::assertStringContainsString('Automation', (string) $runs[0]->getGroup()->getReason());
    }

    public function testAnAutomationThatDoesNotTriggerWritesNothing(): void
    {
        $this->prepare();
        // Der Raum misst 20 Grad; die Automation greift erst unter 15.
        $automation = $this->coldRoomAutomation(15.0);

        self::assertSame(0, $this->runner()->run($this->property));
        self::assertSame([], $this->runs()->findForAutomation($automation));
    }

    public function testADisabledAutomationStaysSilent(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);
        $automation->setActive(false);
        $this->automations()->save($automation);

        self::assertSame(0, $this->runner()->run($this->property));
        self::assertSame([], $this->runs()->findForAutomation($automation));
    }

    public function testAnUnmetConditionIsLoggedWithoutSwitching(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);
        $condition = new AutomationCondition(AutomationConditionKind::Weekday);
        // Ohne gewählte Wochentage trifft die Bedingung an keinem Tag zu.
        $automation->addCondition($condition);
        $this->automations()->save($automation);

        self::assertSame(0, $this->runner()->run($this->property));

        $runs = $this->runs()->findForAutomation($automation);
        self::assertCount(1, $runs);
        self::assertSame(AutomationOutcome::ConditionsFailed, $runs[0]->getOutcome());
        self::assertNotNull($runs[0]->getBlockedBy());
        self::assertSame(0, $this->commandGroups()->count([]));
    }

    public function testARunningVacationHoldsTheAutomationBack(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);
        $this->vacation();

        self::assertSame(0, $this->runner()->run($this->property));

        $runs = $this->runs()->findForAutomation($automation);
        self::assertSame(AutomationOutcome::Deferred, $runs[0]->getOutcome());
        self::assertSame(0, $this->commandGroups()->count([]));
    }

    public function testAnAutomationBuiltForTheVacationStillSwitches(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);
        $automation->setOverridesAbsence(true);
        $this->automations()->save($automation);
        $this->vacation();

        self::assertSame(1, $this->runner()->run($this->property));
    }

    public function testTheDailyLimitSwitchesTheAutomationOffAndSaysSo(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);
        $automation->setDailyLimit(1);
        $this->automations()->save($automation);

        // Schwingt die Bedingung, tritt der Auslöser immer wieder ein.
        self::assertSame(1, $this->runner()->run($this->property));
        $this->measure(25.0, '-40 seconds');
        self::assertSame(0, $this->runner()->run($this->property));
        $this->measure(20.0, '-20 seconds');
        self::assertSame(0, $this->runner()->run($this->property));

        // Abschalten und nicht drosseln: Eine schwingende Bedingung fällt so auf.
        self::assertFalse($this->automations()->findForProperty($this->property)[0]->isActive());

        $outcomes = array_map(
            static fn (AutomationRun $run): AutomationOutcome => $run->getOutcome(),
            $this->runs()->findForAutomation($automation),
        );
        self::assertContains(AutomationOutcome::LimitReached, $outcomes);
        self::assertContains(AutomationOutcome::Executed, $outcomes);
    }

    public function testALastingStateActsOnceAndStaysOn(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);

        $executed = [
            $this->runner()->run($this->property),
            $this->runner()->run($this->property),
            $this->runner()->run($this->property),
        ];

        self::assertSame([1, 0, 0], $executed);

        // Ein dauerhaft kalter Raum ist kein Grund, sich abzuschalten oder das Protokoll zu füllen.
        self::assertTrue($automation->isActive());
        self::assertCount(1, $this->runs()->findForAutomation($automation));
        self::assertCount(1, $this->commandGroups()->findAll());
    }

    public function testAStateThatEndsAndReturnsActsAgain(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);

        self::assertSame(1, $this->runner()->run($this->property));
        $this->measure(25.0, '-40 seconds');
        self::assertSame(0, $this->runner()->run($this->property));
        self::assertFalse($automation->isTriggerHeld());

        $this->measure(20.0, '-20 seconds');
        self::assertSame(1, $this->runner()->run($this->property));
    }

    public function testChangingTheTriggerStartsAnew(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);
        $first = $this->runner()->run($this->property);

        $automation->setTriggerValue(21.0);
        $this->automations()->save($automation);

        self::assertSame([1, 1], [$first, $this->runner()->run($this->property)]);
    }

    public function testATimeTriggerFiresOnceInItsWindow(): void
    {
        $this->prepare();
        $automation = $this->timeAutomation();
        // Bei der Höchstzahl eins wäre ein zweiter Treffer im Fenster schon das Abschalten.
        $automation->setDailyLimit(1);
        $this->automations()->save($automation);

        self::assertSame(1, $this->runner()->run($this->property));
        self::assertSame(0, $this->runner()->run($this->property));

        self::assertTrue($this->automations()->findForProperty($this->property)[0]->isActive());
        self::assertCount(1, $this->runs()->findForAutomation($automation));
    }

    public function testANotificationGoesIntoTheQueueAndChangesNothing(): void
    {
        $this->prepare();
        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, 22.0);
        $action = new AutomationAction(AutomationActionKind::Notify);
        $action->setChannel($this->channel());
        $automation->addAction($action);
        $this->automations()->save($automation);

        self::assertSame(1, $this->runner()->run($this->property));
        self::assertSame(1, $this->service(NotificationRepository::class)->count([]));
        // Eine Benachrichtigung greift nicht in die Wohnung ein.
        self::assertSame(0, $this->commandGroups()->count([]));
    }

    public function testANotificationAlsoGoesOutDuringAVacation(): void
    {
        $this->prepare();
        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, 22.0);
        $action = new AutomationAction(AutomationActionKind::Notify);
        $action->setChannel($this->channel());
        $automation->addAction($action);
        $this->automations()->save($automation);
        $this->vacation();

        // Wer verreist ist, will erst recht erfahren, was zu Hause geschieht.
        self::assertSame(1, $this->runner()->run($this->property));
        self::assertSame(1, $this->service(NotificationRepository::class)->count([]));
    }

    public function testAProfileActionAppliesItsTemperature(): void
    {
        $this->prepare();
        $profile = new HeatingProfile($this->property, 'Nacht', 17.0);
        $this->service(HeatingProfileRepository::class)->save($profile);

        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, 22.0);
        $action = new AutomationAction(AutomationActionKind::ApplyProfile);
        $action->setProfile($profile);
        $automation->addAction($action);
        $this->automations()->save($automation);

        self::assertSame(1, $this->runner()->run($this->property));
        self::assertSame(1, $this->commandGroups()->count([]));
    }

    public function testAGroupActionSwitchesItsDevices(): void
    {
        $this->prepare();
        $group = new DeviceGroup($this->property, 'Erdgeschoss');
        $group->addDevice($this->device);
        $this->service(DeviceGroupRepository::class)->save($group);

        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, 22.0);
        $action = new AutomationAction(AutomationActionKind::SwitchGroup);
        $action->setGroup($group);
        $action->setValue(22.0);
        $automation->addAction($action);
        $this->automations()->save($automation);

        self::assertSame(1, $this->runner()->run($this->property));
        self::assertSame(1, $this->commandGroups()->count([]));
    }

    public function testTheLaterActionWinsForTheSameDevice(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);

        $second = new AutomationAction(AutomationActionKind::SetTarget);
        $second->setRoom($this->room);
        $second->setValue(24.0);
        $automation->addAction($second);
        $this->automations()->save($automation);

        $this->runner()->run($this->property);

        // Eine Befehlsgruppe, ein Befehl je Gerät: Die Reihenfolge ist Absicht.
        $groups = $this->commandGroups()->findAll();
        self::assertCount(1, $groups);
        self::assertCount(1, $groups[0]->getCommands());
    }

    public function testTheDryRunShowsTheActionsAndExecutesNothing(): void
    {
        $this->prepare();
        $automation = $this->coldRoomAutomation(22.0);

        $verdict = $this->service(AutomationDryRun::class)->now($automation);

        self::assertTrue($verdict->acts());
        self::assertCount(1, $verdict->plans);
        self::assertNotSame([], $verdict->changes());
        // Nachweislich nichts ausgeführt: keine Gruppe, kein Lauf.
        self::assertSame(0, $this->commandGroups()->count([]));
        self::assertSame([], $this->runs()->findForAutomation($automation));
    }

    public function testTheDryRunLooksBackAndCounts(): void
    {
        $this->prepare();
        $automation = $this->automationFor(AutomationTriggerKind::Time, null);
        $automation->setTriggerHour(6);
        $automation->setTriggerMinute(0);
        $action = new AutomationAction(AutomationActionKind::SetTarget);
        $action->setRoom($this->room);
        $action->setValue(22.0);
        $automation->addAction($action);
        $this->automations()->save($automation);

        $report = $this->service(AutomationDryRun::class)->looking($automation, 3);

        // Ein Zeitauslöser trifft je Tag genau einmal — daran fällt eine falsch gebaute
        // Automation auf.
        self::assertSame(3, $report->days);
        self::assertSame(3, $report->hits);
        self::assertEqualsWithDelta(1.0, $report->perDay(), 0.01);
        self::assertSame(0, $this->commandGroups()->count([]));
    }

    public function testTheDryRunWalksThroughTheRepeatedHourOfTheClockChange(): void
    {
        $this->prepare();
        $automation = $this->automationFor(AutomationTriggerKind::Time, null);
        $automation->setTriggerHour(6);
        $automation->setTriggerMinute(0);
        $this->automations()->save($automation);

        $report = (new AutomationDryRun(
            $this->service(AutomationInputFactory::class),
            $this->service(AutomationEvaluator::class),
            new MockClock('2026-10-26 12:00:00 UTC'),
        ))->looking($automation, 2);

        // Zwei Kalendertage über die Umstellung sind 49 Stunden, und jede wird abgeschritten.
        self::assertSame(49 * 60, $report->steps * TimeTrigger::WINDOW);
    }

    public function testAnIncompleteActionRefusesInsteadOfActing(): void
    {
        $this->prepare();
        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, 22.0);

        // Eine Verstellung ohne Betrag und eine Gruppe ohne Gruppe: Beide sagen es, statt
        // stillschweigend nichts zu tun.
        $change = new AutomationAction(AutomationActionKind::ChangeTarget);
        $change->setRoom($this->room);
        $automation->addAction($change);

        $group = new AutomationAction(AutomationActionKind::SwitchGroup);
        $group->setValue(21.0);
        $automation->addAction($group);
        $this->automations()->save($automation);

        $verdict = $this->service(AutomationDryRun::class)->now($automation);

        self::assertCount(2, $verdict->plans);
        self::assertSame('automation.refused.incomplete', $verdict->plans[0]->refusal);
        self::assertSame('automation.refused.incomplete', $verdict->plans[1]->refusal);
        self::assertSame([], $verdict->changes());
    }

    public function testAChangeTargetActionWithoutAReadableValueChangesNothing(): void
    {
        $this->prepare();
        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, 22.0);
        $action = new AutomationAction(AutomationActionKind::ChangeTarget);
        $action->setRoom($this->room);
        $action->setValue(2.0);
        $automation->addAction($action);
        $this->automations()->save($automation);

        $verdict = $this->service(AutomationDryRun::class)->now($automation);

        // Der Bezugswert wird frisch an der Anlage gelesen. Ist er nicht zu lesen, entsteht
        // kein Zielwert — und keine erfundene Null.
        self::assertCount(1, $verdict->plans);
        self::assertNull($verdict->plans[0]->refusal);
        self::assertSame([], $verdict->changes());
        self::assertSame(0, $this->commandGroups()->count([]));
    }

    public function testTheInputCarriesWindowStatesAndSunTimes(): void
    {
        $this->prepare();
        $this->property->setLatitude('52.520000');
        $this->property->setLongitude('13.405000');
        $this->service(PropertyRepository::class)->save($this->property);

        $this->device->addCapability(Capability::WindowRead);
        $this->service(SmartHomeDeviceRepository::class)->save($this->device);
        $this->service(MeasurementRepository::class)->saveAll([new Measurement(
            $this->device,
            $this->now()->modify('-2 minutes'),
            MeasurementMetric::Window,
            1.0,
        )]);

        $input = $this->service(AutomationInputFactory::class)->for($this->property);

        self::assertTrue($input->knowsWindow($this->device));
        self::assertTrue($input->isWindowOpen($this->device));
        // Aus den Koordinaten gerechnet, nicht abgerufen.
        self::assertNotNull($input->sunrise);
        self::assertNotNull($input->sunset);
        self::assertFalse($input->absent);
    }

    public function testWithoutALocationThereAreNoSunTimes(): void
    {
        $this->prepare();

        $input = $this->service(AutomationInputFactory::class)->for($this->property);

        // Ein geschätzter Sonnenaufgang läge im Dezember um anderthalb Stunden daneben.
        self::assertNull($input->sunrise);
        self::assertNull($input->sunset);
        self::assertFalse($input->knowsWindow($this->device));
    }

    public function testARunningVacationReachesTheInput(): void
    {
        $this->prepare();
        $this->vacation();

        $input = $this->service(AutomationInputFactory::class)->for($this->property);

        self::assertTrue($input->absent);
        self::assertFalse($input->overridden);
    }

    public function testAProfileWithARoomReachesOnlyThatRoom(): void
    {
        $this->prepare();
        $profile = new HeatingProfile($this->property, 'Bad warm', 23.0);
        $this->service(HeatingProfileRepository::class)->save($profile);

        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, 22.0);
        $action = new AutomationAction(AutomationActionKind::ApplyProfile);
        $action->setProfile($profile);
        $action->setRoom($this->room);
        $automation->addAction($action);
        $this->automations()->save($automation);

        $verdict = $this->service(AutomationDryRun::class)->now($automation);

        self::assertCount(1, $verdict->changes());
        self::assertSame(23.0, $verdict->changes()[0]->celsius);
    }

    public function testAProfileWithoutARoomReachesEveryDevice(): void
    {
        $this->prepare();
        $profile = new HeatingProfile($this->property, 'Ganzes Haus', 19.0);
        $this->service(HeatingProfileRepository::class)->save($profile);

        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, 22.0);
        $action = new AutomationAction(AutomationActionKind::ApplyProfile);
        $action->setProfile($profile);
        $automation->addAction($action);
        $this->automations()->save($automation);

        // Ohne Raum gilt das Profil für das ganze Objekt.
        $verdict = $this->service(AutomationDryRun::class)->now($automation);

        self::assertCount(1, $verdict->changes());
    }

    private function prepare(): void
    {
        $this->property = $this->createProperty('Haus');
        $unit = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($unit, 'Bad');

        $connection = new SmartHomeConnection($this->property, 'Anlage', 'fake', 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $this->device = new SmartHomeDevice($connection, 'ext-1', 'Thermostat Bad');
        $this->device->setRoom($this->room);
        $this->device->addCapability(Capability::TemperatureWrite);
        $this->device->addCapability(Capability::TemperatureRead);
        $this->device->setTargetRange(new TemperatureRange(8.0, 28.0, 0.5));
        $this->device->reportedAt($this->now());
        $this->service(SmartHomeDeviceRepository::class)->save($this->device);

        $this->measure(20.0);
    }

    /**
     * Eine Automation, die unter einer Schwelle das Bad wärmer stellt.
     */
    private function coldRoomAutomation(float $threshold): Automation
    {
        $automation = $this->automationFor(AutomationTriggerKind::TemperatureBelow, $threshold);

        $action = new AutomationAction(AutomationActionKind::SetTarget);
        $action->setRoom($this->room);
        $action->setValue(22.0);
        $automation->addAction($action);
        $this->automations()->save($automation);

        return $automation;
    }

    /**
     * Eine Automation, deren Zeitpunkt gerade erreicht ist. Die Stunde gilt in der Zone des
     * Objekts, daher die Umrechnung; ohne Wochentage träfe die Bedingung nie zu.
     */
    private function timeAutomation(): Automation
    {
        $now = $this->service(ClockInterface::class)->now()
            ->setTimezone(new \DateTimeZone($this->property->getTimezone()));

        $automation = new Automation($this->property, 'Morgens', AutomationTriggerKind::Time);
        $automation->setTriggerHour((int) $now->format('G'));
        $automation->setTriggerMinute((int) $now->format('i'));
        $automation->setWeekdays([1, 2, 3, 4, 5, 6, 7]);

        $action = new AutomationAction(AutomationActionKind::SetTarget);
        $action->setRoom($this->room);
        $action->setValue(20.0);
        $automation->addAction($action);

        return $automation;
    }

    private function automationFor(AutomationTriggerKind $trigger, ?float $value): Automation
    {
        $automation = new Automation($this->property, 'Probe', $trigger);
        $automation->setTriggerRoom($this->room);
        $automation->setTriggerValue($value);
        $this->automations()->save($automation);

        return $automation;
    }

    private function channel(): NotificationChannel
    {
        $channel = new NotificationChannel($this->property, 'Postfach', NotificationChannelKind::Mail);
        $channel->setRecipient('wer@example.org');
        $this->service(NotificationChannelRepository::class)->save($channel);

        return $channel;
    }

    private function vacation(): void
    {
        $override = new TemporaryOverride(
            $this->property,
            'Urlaub',
            OverrideKind::Vacation,
            $this->now()->modify('-1 day'),
            $this->now()->modify('+1 day'),
        );
        $override->setCelsius(16.0);
        // Der Zustand entsteht sonst über eine Befehlsgruppe; hier interessiert nur, dass
        // eine Auszeit läuft.
        $state = new \ReflectionProperty($override, 'state');
        $state->setValue($override, OverrideState::Active);
        $this->service(TemporaryOverrideRepository::class)->save($override);
    }

    private function measure(float $celsius, string $ago = '-1 minute'): void
    {
        $measurement = new Measurement(
            $this->device,
            $this->now()->modify($ago),
            MeasurementMetric::Temperature,
            $celsius,
        );
        $this->service(MeasurementRepository::class)->saveAll([$measurement]);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function runner(): AutomationRunner
    {
        return $this->service(AutomationRunner::class);
    }

    private function automations(): AutomationRepository
    {
        return $this->service(AutomationRepository::class);
    }

    private function runs(): AutomationRunRepository
    {
        return $this->service(AutomationRunRepository::class);
    }

    private function commandGroups(): ControlCommandGroupRepository
    {
        return $this->service(ControlCommandGroupRepository::class);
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
