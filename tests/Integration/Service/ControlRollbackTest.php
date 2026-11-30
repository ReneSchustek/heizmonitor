<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\ControlCommandGroup;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\ControlGroupState;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Port\Exception\NotReachableException;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\ControlCommandRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ControlExecutor;
use App\Service\ControlRollback;
use App\Service\CurrentTargets;
use App\Service\DeviceDiscovery;
use App\Service\HeatingControlService;
use App\Service\PreviousState;
use App\Service\SettingService;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Die Rücknahme einer Steueraktion.
 *
 * Zurückgenommen wird nur, was ehrlich möglich ist. Eine Rücknahme, die manchmal einen
 * geratenen Wert setzt, ist gefährlicher als keine — deshalb wird hier vor allem geprüft,
 * wann sie nicht angeboten wird.
 */
final class ControlRollbackTest extends KernelTestCase
{
    use CreatesStructure;

    public function testAnExecutedActionCanBeTakenBack(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);

        self::assertTrue($this->rollback()->isAvailable($group));

        $plan = $this->rollback()->plan($group);

        self::assertCount(1, $plan->changes);
        self::assertEqualsWithDelta(21.0, $plan->changes[0]->previous, 0.001);
        self::assertEqualsWithDelta(19.0, $plan->changes[0]->applied, 0.001);
        self::assertFalse($plan->hasDrift());

        $result = $this->rollback()->apply($plan, 'Doch nicht');

        self::assertTrue($result->accepted);
        self::assertNotNull($result->group);
        // Eine neue Aktion, die auf die alte verweist — die alte bleibt unverändert.
        self::assertTrue($result->group->isRollback());
        self::assertSame($group->getId(), $result->group->getRestores()?->getId());
        self::assertSame(ControlGroupState::Completed, $group->getState());
    }

    public function testTheRollbackSetsTheValueOfBefore(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);

        $result = $this->rollback()->apply($this->rollback()->plan($group), 'Doch nicht');
        self::assertNotNull($result->group);

        foreach ($result->group->getCommands() as $command) {
            $this->service(ControlExecutor::class)->execute($command);
        }

        self::assertEqualsWithDelta(21.0, $this->currentTarget($device), 0.001);
    }

    public function testACommandWithoutAPreviousStateIsNamedAndLeftOut(): void
    {
        self::bootKernel();
        $device = $this->device();
        $group = $this->failedAction($device);

        $plan = $this->rollback()->plan($group);

        self::assertSame([], $plan->changes);
        self::assertCount(1, $plan->excluded);
        self::assertSame('control.rollback.no_previous_state', $plan->excluded[0]->reason);
        self::assertFalse($this->rollback()->isAvailable($group));
    }

    public function testAValueChangedSinceTheActionIsWarnedAbout(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);

        // Jemand anderes greift ein — ein Zeitplan, ein Handgriff am Thermostat.
        $this->setTarget($device, 23.0);

        $plan = $this->rollback()->plan($group);

        self::assertTrue($plan->hasDrift());
        self::assertTrue($plan->changes[0]->drifted());
        self::assertEqualsWithDelta(23.0, $plan->changes[0]->current, 0.001);
    }

    public function testAnUnreachableSystemMakesNoClaimAboutDrift(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);
        $this->service(FakeSmartHomeProvider::class)->failWith(new NotReachableException('Kein Weg dorthin.'));

        $plan = $this->rollback()->plan($group);

        self::assertNull($plan->changes[0]->current);
        self::assertFalse($plan->hasDrift());
    }

    public function testARollbackCannotBeTakenBackItself(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);

        $result = $this->rollback()->apply($this->rollback()->plan($group), 'Doch nicht');
        self::assertNotNull($result->group);

        foreach ($result->group->getCommands() as $command) {
            $this->service(ControlExecutor::class)->execute($command);
        }

        // Wer den Ausgangszustand wiederhaben will, führt die ursprüngliche Aktion erneut
        // aus. Eine Kette von Rücknahmen wüsste niemand mehr zu lesen.
        self::assertFalse($this->rollback()->isAvailable($result->group));
    }

    public function testAfterTheWindowThereIsNoRollback(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->setTarget($device, 21.0);
        $group = $this->executedAction($device, 19.0);

        $this->service(SettingService::class)->set('control.rollback_window', 'PT1H', null);

        // Zwei Stunden später: Der Zustand von damals ist überholt — ein Zeitplan oder ein
        // Handgriff am Thermostat hat längst eingegriffen.
        $later = $this->rollbackAt('+2 hours');

        self::assertFalse($later->isAvailable($group));
        self::assertFalse($later->apply($later->plan($group), 'Zu spät')->accepted);
    }

    public function testARunningActionIsNotOfferedForRollback(): void
    {
        self::bootKernel();
        $device = $this->device();
        $this->service(HeatingControlService::class)->setTargetTemperature($device, 19.0, 'Von Hand');

        $group = $this->service(ControlCommandGroupRepository::class)->findAll()[0];

        // Noch nicht durch: Was nicht gesetzt ist, lässt sich nicht zurücknehmen.
        self::assertFalse($this->rollback()->isAvailable($group));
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

    private function setTarget(SmartHomeDevice $device, float $celsius): void
    {
        $this->service(FakeSmartHomeProvider::class)->execute(
            new ControlAction($device->getExternalId(), Capability::TemperatureWrite, $celsius, 'Vorbereitung'),
        );
    }

    private function executedAction(SmartHomeDevice $device, float $celsius): ControlCommandGroup
    {
        $result = $this->service(HeatingControlService::class)->setTargetTemperature($device, $celsius, 'Von Hand');
        self::assertNotNull($result->group);

        foreach ($this->service(ControlCommandRepository::class)->findAll() as $command) {
            $this->service(ControlExecutor::class)->execute($command);
        }

        return $result->group;
    }

    /**
     * Eine Aktion, die scheiterte, bevor sie den Vorzustand lesen konnte.
     */
    private function failedAction(SmartHomeDevice $device): ControlCommandGroup
    {
        $result = $this->service(HeatingControlService::class)->setTargetTemperature($device, 19.0, 'Von Hand');
        self::assertNotNull($result->group);

        $this->service(FakeSmartHomeProvider::class)->failWith(new NotReachableException('Kein Weg dorthin.'));

        foreach ($this->service(ControlCommandRepository::class)->findAll() as $command) {
            $this->service(ControlExecutor::class)->execute($command);
        }

        $this->service(FakeSmartHomeProvider::class)->failWith(null);

        return $result->group;
    }

    private function rollback(): ControlRollback
    {
        return $this->service(ControlRollback::class);
    }

    /**
     * Dieselbe Rücknahme, aber zu einem späteren Zeitpunkt gesehen.
     */
    private function rollbackAt(string $moment): ControlRollback
    {
        return new ControlRollback(
            $this->service(ControlCommandGroupRepository::class),
            $this->service(HeatingControlService::class),
            $this->service(PreviousState::class),
            $this->service(CurrentTargets::class),
            $this->service(SettingService::class),
            new MockClock(new \DateTimeImmutable($moment)),
        );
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
