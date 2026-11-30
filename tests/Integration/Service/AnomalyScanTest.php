<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Anomaly;
use App\Entity\AnomalyRule;
use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\Enum\AnomalyState;
use App\Enum\FindingSeverity;
use App\Repository\AnomalyRepository;
use App\Repository\AnomalyRuleRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\AnomalyScan;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Der Prüflauf, der aus Beobachtungen fortgeschriebene Auffälligkeiten macht.
 *
 * Eine fortdauernde Auffälligkeit ist ein Datensatz. Ein Eintrag je Lauf ergäbe bei
 * einem seit drei Tagen nicht erreichbaren Gerät über achthundert Zeilen, und niemand liest
 * die achthundertste.
 *
 * Eine verworfene kehrt für eine Weile nicht zurück. Sonst wäre das Verwerfen eine
 * Schaltfläche ohne Wirkung.
 *
 * Geprüft wird an der Regel „Gerät nicht erreichbar": Sie hängt an einem einzigen Zeitpunkt
 * am Gerät und lässt sich damit ohne Messreihe stellen.
 */
final class AnomalyScanTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    private SmartHomeDevice $device;

    public function testAnUnreachableDeviceBecomesAnAnomaly(): void
    {
        $this->prepare('-3 hours');

        self::assertSame(1, $this->scan()->run($this->property, true));

        $found = $this->anomalies()->findFiltered($this->property, null, null, null, null);
        self::assertCount(1, $found);
        self::assertSame(AnomalyKind::DeviceUnreachable, $found[0]->getKind());
        self::assertSame(FindingSeverity::Critical, $found[0]->getSeverity());
        self::assertSame($this->device->getId(), $found[0]->getDevice()?->getId());
    }

    public function testASecondRunWritesNoSecondRecord(): void
    {
        $this->prepare('-3 hours');
        $this->scan()->run($this->property, true);

        self::assertSame(0, $this->scan()->run($this->property, true));
        self::assertCount(1, $this->anomalies()->findFiltered($this->property, null, null, null, null));
    }

    public function testTheObservationGrowsWithTheSecondRun(): void
    {
        $this->prepare('-3 hours');
        $this->scan()->run($this->property, true);
        $first = $this->only();
        $started = $first->getStartedAt();

        $this->scan()->run($this->property, true);
        $second = $this->only();

        // Der Beginn bleibt, wo er war; nur der letzte Blick wandert mit.
        self::assertEquals($started, $second->getStartedAt());
        self::assertGreaterThanOrEqual($first->getLastSeenAt(), $second->getLastSeenAt());
    }

    public function testAReachableDeviceEndsTheAnomaly(): void
    {
        $this->prepare('-3 hours');
        $this->scan()->run($this->property, true);

        $this->device->reportedAt($this->service(ClockInterface::class)->now());
        $this->service(SmartHomeDeviceRepository::class)->save($this->device);
        $this->scan()->run($this->property, true);

        // Sie verschwindet nicht: Was einmal auffiel, bleibt nachlesbar.
        $found = $this->only();
        self::assertFalse($found->stillRuns());
        self::assertNotNull($found->getEndedAt());
    }

    public function testADismissedAnomalyStaysSilentForItsPeriod(): void
    {
        $this->prepare('-3 hours');
        $this->scan()->run($this->property, true);

        $anomaly = $this->only();
        $now = $this->service(ClockInterface::class)->now();
        $anomaly->dismiss($now, null, 'Gerät hängt im Keller.');
        $anomaly->end($now);
        $this->anomalies()->save($anomaly);

        self::assertSame(0, $this->scan()->run($this->property, true));
        self::assertCount(1, $this->anomalies()->findFiltered($this->property, null, null, null, null));
    }

    public function testADisabledRuleProducesNothing(): void
    {
        $this->prepare('-3 hours');

        $rule = new AnomalyRule($this->property, AnomalyKind::DeviceUnreachable);
        $rule->setActive(false);
        $this->service(AnomalyRuleRepository::class)->save($rule);

        self::assertSame(0, $this->scan()->run($this->property, true));
        self::assertSame([], $this->anomalies()->findFiltered($this->property, null, null, null, null));
    }

    public function testARuleCanRaiseTheSeverity(): void
    {
        $this->prepare('-3 hours');

        $rule = new AnomalyRule($this->property, AnomalyKind::DeviceUnreachable);
        $rule->setSeverity(FindingSeverity::Info);
        $this->service(AnomalyRuleRepository::class)->save($rule);

        $this->scan()->run($this->property, true);

        self::assertSame(FindingSeverity::Info, $this->only()->getSeverity());
    }

    public function testARecentlySeenDeviceIsNoAnomaly(): void
    {
        $this->prepare('-1 minute');

        self::assertSame(0, $this->scan()->run($this->property, true));
        self::assertSame([], $this->anomalies()->findFiltered($this->property, null, null, null, null));
    }

    public function testOnlyOpenAnomaliesAreCounted(): void
    {
        $this->prepare('-3 hours');
        $this->scan()->run($this->property, true);

        self::assertSame(1, $this->anomalies()->countOpen($this->property));

        $anomaly = $this->only();
        $anomaly->resolve($this->service(ClockInterface::class)->now(), null, null);
        $this->anomalies()->save($anomaly);

        self::assertSame(0, $this->anomalies()->countOpen($this->property));
        self::assertCount(
            0,
            $this->anomalies()->findOpenAtLeast($this->property, [FindingSeverity::Critical]),
        );
    }

    public function testTheOverviewFiltersByState(): void
    {
        $this->prepare('-3 hours');
        $this->scan()->run($this->property, true);

        self::assertCount(
            1,
            $this->anomalies()->findFiltered($this->property, AnomalyState::Open, null, null, null),
        );
        self::assertCount(
            0,
            $this->anomalies()->findFiltered($this->property, AnomalyState::Resolved, null, null, null),
        );
    }

    public function testAKindWithoutARoomIsLookedUpWithoutOne(): void
    {
        // Ein leerer Raum heißt ausdrücklich „ohne" und nicht „egal": Sonst fände die Suche
        // eine Auffälligkeit eines fremden Raums und schriebe sie fort.
        $this->prepare('-3 hours');
        $this->scan()->run($this->property, true);

        self::assertNull($this->anomalies()->findRunning(
            AnomalyKind::UnknownMeterDevice,
            $this->property,
            null,
            null,
        ));
        self::assertNull($this->anomalies()->findLastDismissed(
            AnomalyKind::DeviceUnreachable,
            $this->property,
            null,
            null,
        ));
    }

    /**
     * Ein Objekt mit einem Gerät, dessen letzter Kontakt so lange zurückliegt.
     */
    private function prepare(string $contactAgo): void
    {
        $this->property = $this->createProperty('Haus');
        $unit = $this->createUnit($this->property, 'Wohnung');
        $room = $this->createRoom($unit, 'Bad');

        $connection = new SmartHomeConnection($this->property, 'Anlage', 'fake', 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $this->device = new SmartHomeDevice($connection, 'ext-1', 'Thermostat Bad');
        $this->device->setRoom($room);
        $this->device->reportedAt($this->service(ClockInterface::class)->now()->modify($contactAgo));
        $this->service(SmartHomeDeviceRepository::class)->save($this->device);
    }

    private function only(): Anomaly
    {
        $found = $this->anomalies()->findFiltered($this->property, null, null, null, null);
        self::assertCount(1, $found);

        return $found[0];
    }

    private function scan(): AnomalyScan
    {
        return $this->service(AnomalyScan::class);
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
