<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Entity\AuditLog;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\AuditAction;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Was an einem Gerät geschieht, steht im Änderungsprotokoll.
 *
 * Niemand muss daran denken, es einzutragen: Der Eintrag hängt am Schreibvorgang, nicht an
 * der Aufmerksamkeit derjenigen, die die Schreibstelle geschrieben haben.
 */
final class DeviceAuditTest extends KernelTestCase
{
    use CreatesStructure;

    public function testAdoptingADeviceIsRecorded(): void
    {
        self::bootKernel();
        $device = $this->adopted();

        self::assertNotSame([], $this->entriesFor($device));
    }

    public function testRenamingIsRecordedWithBothNames(): void
    {
        self::bootKernel();
        $device = $this->adopted();
        $before = \count($this->entriesFor($device));

        $device->rename('Bad oben');
        $this->devices()->save($device);

        $entries = $this->entriesFor($device);

        self::assertGreaterThan($before, \count($entries));
        self::assertArrayHasKey('name', $entries[0]->getChanges());
    }

    public function testChangingTheRoomIsRecorded(): void
    {
        self::bootKernel();
        $device = $this->adopted();
        $room = $this->createRoom($this->createUnit($device->getConnection()->getProperty(), 'Wohnung'), 'Bad');

        $device->setRoom($room);
        $this->devices()->save($device);

        self::assertArrayHasKey('room', $this->entriesFor($device)[0]->getChanges());
    }

    public function testSwitchingOffAndOnAgainIsRecordedTwice(): void
    {
        self::bootKernel();
        $device = $this->adopted();

        $device->setActive(false);
        $this->devices()->save($device);
        $device->setActive(true);
        $this->devices()->save($device);

        // Nur die Änderungen: Der Eintrag über das Anlegen führt jeden Wert auf, auch
        // diesen — er ist aber keine Änderung.
        $changed = array_values(array_filter(
            $this->entriesFor($device),
            static fn (AuditLog $entry): bool => AuditAction::Updated === $entry->getAction()
                && \array_key_exists('active', $entry->getChanges()),
        ));

        self::assertCount(2, $changed);
    }

    /**
     * @return list<AuditLog>
     */
    private function entriesFor(SmartHomeDevice $device): array
    {
        /** @var list<AuditLog> $entries */
        $entries = $this->service(EntityManagerInterface::class)
            ->getRepository(AuditLog::class)
            ->findBy(
                ['subjectType' => 'device', 'subjectId' => (string) $device->getId()],
                ['id' => 'DESC'],
            );

        return $entries;
    }

    private function adopted(): SmartHomeDevice
    {
        $connection = $this->connection();
        $discovery = $this->service(DeviceDiscovery::class);

        return $discovery->adopt($connection, ['fake-1' => null])[0];
    }

    private function connection(): SmartHomeConnection
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function devices(): SmartHomeDeviceRepository
    {
        return $this->service(SmartHomeDeviceRepository::class);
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
