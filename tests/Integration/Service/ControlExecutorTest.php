<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\ControlCommand;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\ControlCommandState;
use App\Enum\ControlGroupState;
use App\Enum\OperatingMode;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Exception\NotReachableException;
use App\Repository\ControlCommandRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ControlExecutor;
use App\Service\DeviceDiscovery;
use App\Service\HeatingControlService;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Lock\LockFactory;

/**
 * Die Ausführung eines Steuerbefehls.
 *
 * Hier greift die Anwendung in die Wohnung ein. Geprüft wird deshalb die ganze Kette:
 * Vorzustand lesen, setzen, nachlesen, vergleichen — und was geschieht, wenn eine Stufe
 * davon nicht geht.
 */
final class ControlExecutorTest extends KernelTestCase
{
    use CreatesStructure;

    public function testATargetIsSetAndVerified(): void
    {
        self::bootKernel();
        $device = $this->device();
        $command = $this->plan($device, 19.5);

        $this->executor()->execute($command);

        self::assertSame(ControlCommandState::Success, $command->getState());
        self::assertNotNull($command->getStartedAt());
        self::assertNotNull($command->getFinishedAt());
        // Der Vorzustand steht dabei — ohne ihn gäbe es keine Rücknahme.
        self::assertArrayHasKey('target', (array) $command->getPreviousState());
        self::assertSame(ControlGroupState::Completed, $command->getGroup()->getState());
    }

    public function testTheReachedValueIsReadBack(): void
    {
        self::bootKernel();
        $device = $this->device();
        $command = $this->plan($device, 19.5);

        $this->executor()->execute($command);

        // Die Attrappe merkt sich den gesetzten Wert — genau das prüft die Gegenprobe.
        $readings = $this->service(FakeSmartHomeProvider::class)->readAll();
        $target = null;

        foreach ($readings as $reading) {
            if ($reading->externalId === $device->getExternalId()) {
                $target = $reading->values['temperature.target'] ?? null;
            }
        }

        self::assertEqualsWithDelta(19.5, (float) $target, 0.001);
    }

    public function testACommandIsExecutedOnlyOnce(): void
    {
        self::bootKernel();
        $device = $this->device();
        $command = $this->plan($device, 19.5);

        $this->executor()->execute($command);
        $finishedAt = $command->getFinishedAt();

        // Zweimal zugestellt: Ein zweites Setzen wäre ein zweiter Eingriff in die Wohnung.
        $this->executor()->execute($command);

        self::assertSame($finishedAt, $command->getFinishedAt());
    }

    public function testAnAbandonedCommandIsFailedAndNotSentAgain(): void
    {
        $command = $this->plan($this->device(), 22.0);
        // Ein Lauf, der mitten drin starb: begonnen, nie beendet.
        $command->begin(new \DateTimeImmutable(), null);

        self::assertTrue($this->executor()->execute($command));

        self::assertSame(ControlCommandState::Failed, $command->getState());
        self::assertSame('control.problem.interrupted', $command->getProblem());
    }

    public function testABusyDeviceLeavesTheCommandWaiting(): void
    {
        $command = $this->plan($this->device(), 22.0);
        $lock = $this->service(LockFactory::class)
            ->createLock(\sprintf('control-device-%d', (int) $command->getDevice()->getId()), 60);
        self::assertTrue($lock->acquire());

        $done = $this->executor()->execute($command);
        $lock->release();

        self::assertFalse($done);
        self::assertTrue($command->isPending());
    }

    public function testAnUnreachableSystemEndsInAFailedCommand(): void
    {
        self::bootKernel();
        $device = $this->device();
        $command = $this->plan($device, 19.5);
        $this->service(FakeSmartHomeProvider::class)->failWith(new NotReachableException('Kein Weg dorthin.'));

        $this->executor()->execute($command);

        self::assertSame(ControlCommandState::Failed, $command->getState());
        self::assertSame(ControlGroupState::Failed, $command->getGroup()->getState());
        self::assertNotNull($command->getProblem());
        // Ohne lesbaren Vorzustand ist der Befehl von der Rücknahme ausgenommen.
        self::assertNull($command->getPreviousState());
        self::assertFalse($command->isReversible());
    }

    public function testARelativeChangeUsesTheStateReadJustBefore(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->service(HeatingControlService::class)->setTargetTemperature($device, 22.0, 'Vorbereitung');
        $this->executor()->execute($this->commands()->findAll()[0]);

        $this->service(HeatingControlService::class)->changeTargetTemperature($device, -2.0, 'Zu warm');
        $command = $this->commands()->findAll()[1];
        $this->executor()->execute($command);

        // 22,0 minus 2,0: Der Bezugswert kommt aus dem Vorzustand, nicht aus der Nachricht.
        self::assertSame(ControlCommandState::Success, $command->getState());
        self::assertEqualsWithDelta(22.0, (float) ((array) $command->getPreviousState())['target'], 0.001);
    }

    public function testARelativeChangeOutOfRangeFailsInsteadOfBeingRounded(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->service(HeatingControlService::class)->changeTargetTemperature($device, 20.0, 'Viel zu warm');
        $command = $this->commands()->findAll()[0];

        $this->executor()->execute($command);

        // Der Regelbereich endet bei 28 Grad; gerundet wird nicht.
        self::assertSame(ControlCommandState::Failed, $command->getState());
        self::assertSame('control.problem.out_of_range', $command->getProblem());
    }

    public function testAGroupWithOneFailedAndOneGoodCommandIsPartiallyFailed(): void
    {
        self::bootKernel();
        $first = $this->device('fake-1');
        $second = $this->device('fake-2', $first->getConnection());

        $group = $this->plan($first, 19.5)->getGroup();
        $failing = new ControlCommand($group, $second, $group->getOperation(), ['celsius' => 99.0], new \DateTimeImmutable());
        $this->commands()->save($failing);

        $this->executor()->execute($this->commands()->findAll()[0]);
        $this->executor()->execute($failing);

        // „Eines von zwei" ist eine andere Lage als „nichts" — und bekommt einen eigenen
        // Zustand.
        self::assertSame(ControlGroupState::PartiallyFailed, $group->getState());
    }

    public function testAnAcceptedButUnappliedCommandCountsAsFailed(): void
    {
        self::bootKernel();
        $device = $this->device();
        $command = $this->plan($device, 19.5);
        $this->service(FakeSmartHomeProvider::class)->acceptWithoutApplying();

        $this->executor()->execute($command);

        // Eine Anlage, die annimmt und nicht ausführt, darf nicht als Erfolg gelten —
        // sonst stünde in der Anwendung eine Temperatur, die im Zimmer niemand eingestellt
        // hat.
        self::assertSame(ControlCommandState::Failed, $command->getState());
        self::assertSame('control.problem.not_applied', $command->getProblem());
    }

    public function testADeviceSwitchedOffInBetweenIsCancelledAndNotFailed(): void
    {
        self::bootKernel();
        $device = $this->device();
        $command = $this->plan($device, 19.5);
        $device->setActive(false);

        $this->executor()->execute($command);

        // Kein Fehlschlag der Anlage: Es wurde nichts gesendet.
        self::assertSame(ControlCommandState::Cancelled, $command->getState());
        self::assertSame('control.problem.device_gone', $command->getProblem());
    }

    public function testAModeIsSetEvenThoughItCannotBeReadBackAsATemperature(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->service(HeatingControlService::class)->setMode($device, OperatingMode::Manual, 'Von Hand');
        $command = $this->commands()->findAll()[0];

        $this->executor()->execute($command);

        // Was sich nicht als Temperatur nachlesen lässt, gilt als ausgeführt, sobald die
        // Anlage bestätigt hat — als Fehlschlag zu werten wäre falsch.
        self::assertSame(ControlCommandState::Success, $command->getState());
    }

    public function testAnExecutedCommandCanBeRolledBack(): void
    {
        self::bootKernel();
        $device = $this->device();
        $command = $this->plan($device, 19.5);
        $this->executor()->execute($command);

        $result = $this->service(HeatingControlService::class)->restorePreviousState($command, 'Doch nicht');

        self::assertTrue($result->accepted);
        self::assertTrue($command->isReversible());

        $restore = $this->commands()->findAll()[1];
        $this->executor()->execute($restore);

        // Zurückgestellt wird auf den gelesenen Vorzustand, nicht auf einen geratenen Wert.
        self::assertSame(ControlCommandState::Success, $restore->getState());
        self::assertSame($command->getPreviousState()['target'] ?? null, $restore->getParameters()['celsius'] ?? null);
    }

    private function plan(SmartHomeDevice $device, float $celsius): ControlCommand
    {
        $result = $this->service(HeatingControlService::class)->setTargetTemperature($device, $celsius, 'Von Hand');

        self::assertTrue($result->accepted);

        return $this->commands()->findAll()[0];
    }

    private function executor(): ControlExecutor
    {
        return $this->service(ControlExecutor::class);
    }

    private function commands(): ControlCommandRepository
    {
        return $this->service(ControlCommandRepository::class);
    }

    private function device(string $externalId = 'fake-1', ?SmartHomeConnection $connection = null): SmartHomeDevice
    {
        if (null === $connection) {
            $connection = new SmartHomeConnection(
                $this->createProperty('Haus'),
                'Anlage',
                FakeSmartHomeProvider::KIND,
                'http://anlage.example',
            );

            $this->service(SmartHomeConnectionRepository::class)->save($connection);
        }

        return $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
    }
}
