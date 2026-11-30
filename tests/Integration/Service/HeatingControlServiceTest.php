<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\ControlCommandState;
use App\Enum\ControlGroupState;
use App\Enum\ControlOperation;
use App\Enum\OperatingMode;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Message\ExecuteControlCommand;
use App\Repository\ControlCommandRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Service\HeatingControlService;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Der Steuerungsdienst.
 *
 * Ab hier ändert die Anwendung etwas in der Wohnung. Ein Fehler heizt oder kühlt
 * tagelang; geprüft wird deshalb vor allem, was nicht geschieht: kein Befehl an ein
 * abgeschaltetes Gerät, keiner an ein Gerät ohne die Fähigkeit, kein gerundeter Wert.
 */
final class HeatingControlServiceTest extends KernelTestCase
{
    use CreatesStructure;

    public function testATargetTemperatureIsPlannedAndOrdered(): void
    {
        self::bootKernel();
        $device = $this->device();

        $result = $this->control()->setTargetTemperature($device, 19.5, 'Von Hand');

        self::assertTrue($result->accepted);
        self::assertNotNull($result->group);
        self::assertSame(ControlOperation::SetTarget, $result->group->getOperation());
        self::assertSame(ControlGroupState::Planned, $result->group->getState());

        $command = $this->commands()->findAll()[0];

        self::assertSame(ControlCommandState::Pending, $command->getState());
        self::assertSame(['celsius' => 19.5], $command->getParameters());
        // Ausgeführt wird asynchron: Die Anfrage wartet nicht auf die Anlage.
        self::assertCount(1, $this->dispatched());
        self::assertInstanceOf(ExecuteControlCommand::class, $this->dispatched()[0]);
    }

    public function testARelativeChangeKeepsTheDeltaAndNotAValue(): void
    {
        self::bootKernel();
        $device = $this->device();

        $this->control()->changeTargetTemperature($device, -2.0, 'Zu warm');

        // Der Bezugswert wird erst bei der Ausführung gelesen — sonst bezöge sich „zwei
        // Grad kälter" auf eine Temperatur von vorhin.
        self::assertSame(['delta' => -2.0], $this->commands()->findAll()[0]->getParameters());
    }

    public function testADeviceWithoutTheCapabilityIsRefusedWithAReason(): void
    {
        self::bootKernel();
        $device = $this->device('fake-4');

        $result = $this->control()->setTargetTemperature($device, 19.5, 'Von Hand');

        self::assertFalse($result->accepted);
        self::assertSame('control.refused.capability', $result->reason);
        // Gar nicht erst angelegt: Es gäbe sonst eine Zeile, die nie etwas werden kann.
        self::assertSame([], $this->commands()->findAll());
        self::assertSame([], $this->dispatched());
    }

    public function testAValueOutsideTheRangeIsRefusedAndNotRounded(): void
    {
        self::bootKernel();
        $device = $this->device();

        $result = $this->control()->setTargetTemperature($device, 30.0, 'Von Hand');

        self::assertFalse($result->accepted);
        self::assertSame('control.refused.out_of_range', $result->reason);
        self::assertSame([], $this->commands()->findAll());
    }

    public function testAValueBesideTheStepIsRefused(): void
    {
        self::bootKernel();
        $device = $this->device();

        // Halbe Grad ja, Zehntel nein: Was das Gerät nicht annimmt, wird nicht gesendet.
        self::assertTrue($this->control()->setTargetTemperature($device, 21.5, 'Von Hand')->accepted);
        self::assertFalse($this->control()->setTargetTemperature($device, 21.3, 'Von Hand')->accepted);
    }

    public function testADeviceWithoutAReportedRangeIsRefused(): void
    {
        self::bootKernel();
        $device = $this->device();
        $device->setTargetRange(null);
        $this->devices()->save($device);

        $result = $this->control()->setTargetTemperature($device, 20.0, 'Von Hand');

        self::assertSame('control.refused.no_range', $result->reason);
    }

    public function testADeactivatedDeviceIsNotAddressed(): void
    {
        self::bootKernel();
        $device = $this->device();
        $device->setActive(false);
        $this->devices()->save($device);

        self::assertSame('control.refused.inactive', $this->control()->setTargetTemperature($device, 20.0, 'Von Hand')->reason);
    }

    public function testAMissingDeviceIsNotAddressed(): void
    {
        self::bootKernel();
        $device = $this->device();
        $device->notReported();
        $this->devices()->save($device);

        self::assertSame('control.refused.offline', $this->control()->setTargetTemperature($device, 20.0, 'Von Hand')->reason);
    }

    public function testAModeCanBeSet(): void
    {
        self::bootKernel();
        $device = $this->device();

        $result = $this->control()->setMode($device, OperatingMode::Manual, 'Von Hand');

        self::assertTrue($result->accepted);
        self::assertSame(['mode' => 'manual'], $this->commands()->findAll()[0]->getParameters());
    }

    public function testComfortAndSavingNeedTheirOwnCapability(): void
    {
        self::bootKernel();
        $device = $this->device();

        // Die Attrappe kann Solltemperatur und Betriebsart, aber weder Komfort- noch
        // Absenktemperatur: Beides wird abgelehnt statt stillschweigend übergangen.
        self::assertSame('control.refused.capability', $this->control()->setComfortTemperature($device, 22.0, 'Von Hand')->reason);
        self::assertSame('control.refused.capability', $this->control()->setSavingTemperature($device, 17.0, 'Von Hand')->reason);
    }

    public function testAVacationNeedsAPeriodInTheRightOrder(): void
    {
        self::bootKernel();
        $device = $this->device();
        $from = new \DateTimeImmutable('2026-07-01');

        self::assertSame(
            'control.refused.bad_period',
            $this->control()->enterVacation([$device], $from, $from->modify('-1 day'), 16.0, 'Urlaub')->reason,
        );
    }

    public function testACommandWithoutAPreviousStateCannotBeRolledBack(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->control()->setTargetTemperature($device, 19.5, 'Von Hand');
        $command = $this->commands()->findAll()[0];

        // Noch nicht ausgeführt, also kein gesicherter Vorzustand — und auf einen
        // geratenen Wert zurückzustellen wäre schlimmer als gar nicht.
        self::assertFalse($command->isReversible());
        self::assertSame('control.refused.not_reversible', $this->control()->restorePreviousState($command, 'Zurück')->reason);
    }

    public function testADeviceThatCanDoMoreGetsMoreDone(): void
    {
        self::bootKernel();
        $device = $this->wellEquippedDevice();
        $from = new \DateTimeImmutable('2026-07-01');

        // Ein Gerät mit den passenden Fähigkeiten bekommt alles, was der Dienst anbietet.
        self::assertTrue($this->control()->setComfortTemperature($device, 22.0, 'Von Hand')->accepted);
        self::assertTrue($this->control()->setSavingTemperature($device, 17.0, 'Von Hand')->accepted);
        $entered = $this->control()->enterVacation([$device], $from, $from->modify('+14 days'), 16.0, 'Urlaub');
        self::assertTrue($entered->accepted);
        self::assertNotNull($entered->group);
        self::assertTrue($this->control()->withdrawVacation($entered->group, 'Zurück')->accepted);
    }

    public function testAVacationCarriesItsPeriodWithTimeZoneAndTemperature(): void
    {
        self::bootKernel();
        $device = $this->wellEquippedDevice();
        $from = new \DateTimeImmutable('2026-07-01 07:30', new \DateTimeZone('Europe/Berlin'));

        $this->control()->enterVacation([$device], $from, $from->modify('+14 days'), 16.0, 'Urlaub');

        // Die Anlage rechnet in Ortszeit; ohne Versatz wäre der Beginn im Sommer um zwei
        // Stunden verschoben.
        self::assertSame(
            ['from' => '2026-07-01T07:30:00+02:00', 'until' => '2026-07-15T07:30:00+02:00', 'celsius' => 16.0],
            $this->commands()->findAll()[0]->getParameters(),
        );
    }

    public function testAVacationLeavesOutWhatCannotTakeIt(): void
    {
        self::bootKernel();
        // Erst übernehmen, dann die Landschaft tauschen: Die zweite kennt das erste Gerät nicht.
        $plain = $this->device('fake-1');
        $able = $this->wellEquippedDevice();
        $from = new \DateTimeImmutable('2026-07-01');

        // Ein Gerät ohne die Fähigkeit hält die Aktion nicht auf; es bleibt außen vor.
        $result = $this->control()->enterVacation([$plain, $able], $from, $from->modify('+1 day'), 16.0, 'Urlaub');

        self::assertTrue($result->accepted);
        self::assertCount(1, $this->commands()->findAll());
        self::assertSame($able, $this->commands()->findAll()[0]->getDevice());
        self::assertSame(
            'control.refused.nothing_to_do',
            $this->control()->enterVacation([$plain], $from, $from->modify('+1 day'), 16.0, 'Urlaub')->reason,
        );
    }

    public function testWithdrawingNamesTheSamePeriod(): void
    {
        self::bootKernel();
        $device = $this->wellEquippedDevice();
        $from = new \DateTimeImmutable('2026-07-01 07:30', new \DateTimeZone('Europe/Berlin'));

        $entered = $this->control()->enterVacation([$device], $from, $from->modify('+2 days'), 16.0, 'Urlaub')->group;
        self::assertNotNull($entered);
        $withdrawn = $this->control()->withdrawVacation($entered, 'Zurück')->group;
        self::assertNotNull($withdrawn);

        // Die Anlage führt eigene Zeiträume; ausgetragen wird genau der eingetragene.
        $original = $entered->getCommands()->first();
        $command = $withdrawn->getCommands()->first();
        self::assertNotFalse($original);
        self::assertNotFalse($command);
        self::assertSame(ControlOperation::DeactivateVacation, $command->getOperation());
        self::assertSame($original->getParameters(), $command->getParameters());
    }

    /**
     * Ein Gerät, das auch Komfort, Absenkung und Urlaub kann.
     */
    private function wellEquippedDevice(): SmartHomeDevice
    {
        $this->service(FakeSmartHomeProvider::class)->useLandscape([[
            'id' => 'fake-9',
            'name' => 'Wohnzimmer',
            'model' => 'Attrappe Thermostat mit allem',
            'base' => 21.0,
            'capabilities' => [
                Capability::TemperatureRead,
                Capability::TemperatureTarget,
                Capability::TemperatureWrite,
                Capability::ComfortWrite,
                Capability::SavingWrite,
                Capability::VacationWrite,
                Capability::ModeRead,
                Capability::ModeWrite,
            ],
            'unknown' => [],
        ]]);

        return $this->device('fake-9');
    }

    /**
     * @return list<object>
     */
    private function dispatched(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_values(array_map(
            static fn (Envelope $envelope): object => $envelope->getMessage(),
            $transport->getSent(),
        ));
    }

    private function control(): HeatingControlService
    {
        return $this->service(HeatingControlService::class);
    }

    private function commands(): ControlCommandRepository
    {
        return $this->service(ControlCommandRepository::class);
    }

    private function devices(): SmartHomeDeviceRepository
    {
        return $this->service(SmartHomeDeviceRepository::class);
    }

    private function device(string $externalId = 'fake-1'): SmartHomeDevice
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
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
