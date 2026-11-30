<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Operations;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\SmartHomeConnection;
use App\Enum\BackupScope;
use App\Enum\ControlOperation;
use App\Enum\FindingSeverity;
use App\Enum\NotificationChannelKind;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\ControlCommandRepository;
use App\Repository\NotificationChannelRepository;
use App\Repository\NotificationRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Backup\BackupService;
use App\Service\DeviceDiscovery;
use App\Service\Operations\BackupCheck;
use App\Service\Operations\ControlCheck;
use App\Service\Operations\DatabaseCheck;
use App\Service\Operations\NotificationCheck;
use App\Service\Operations\QueueCheck;
use App\Service\SettingService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\EmptiesGeneratedFiles;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Was die Betriebsprüfungen melden, wenn eine Schwelle überschritten ist.
 *
 * Die Schwelle steht in den Einstellungen und nicht im Programm. Was auf einem
 * Kleinrechner im Keller normal ist, wäre auf einem Mietserver ein Befund. Geprüft wird
 * deshalb nicht ein fester Wert, sondern dass die eingestellte Schwelle wirkt.
 *
 * Die Warteschlange steht nicht in jeder Datenbank. Läuft sie woanders, gibt es hier
 * nichts zu zählen — und das ist kein Fehler, sondern keine Auskunft.
 */
final class OperationThresholdsTest extends KernelTestCase
{
    use CreatesStructure;
    use EmptiesGeneratedFiles;

    /** Die Tabelle des Doctrine-Transports, wie Messenger sie anlegt. */
    private const string QUEUE_TABLE = 'messenger_messages';

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyGeneratedFiles();
    }

    public function testASlowDatabaseIsNamedAsSuch(): void
    {
        self::bootKernel();
        // Eine Schwelle unterhalb von null überschreitet jede Antwort — auch eine, die in
        // weniger als einer Millisekunde da ist.
        $this->settings()->set(DatabaseCheck::RESPONSE, '-1', null);

        $reading = $this->service(DatabaseCheck::class)->inspect();

        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        self::assertSame('operations.database.slow', $reading->note);
        self::assertSame('-1 ms', $reading->details['operations.limit']);
    }

    public function testABacklogWithoutFailuresSaysWhyItIsMarked(): void
    {
        self::bootKernel();
        $this->createQueueTable();
        $this->settings()->set(QueueCheck::PENDING, '1', null);
        $this->enqueue('async', 3);

        $reading = $this->service(QueueCheck::class)->inspect();

        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        self::assertSame('operations.queue.backlog', $reading->note);
        self::assertSame('1', $reading->details['operations.limit']);
    }

    public function testWithoutAQueueTableThereIsNothingToCount(): void
    {
        self::bootKernel();

        $reading = $this->service(QueueCheck::class)->inspect();

        self::assertSame(FindingSeverity::Info, $reading->severity);
        self::assertSame('operations.queue.no_transport', $reading->note);
    }

    public function testAnEmptyQueueIsUnremarkable(): void
    {
        self::bootKernel();
        $this->createQueueTable();

        $reading = $this->service(QueueCheck::class)->inspect();

        self::assertSame(FindingSeverity::Normal, $reading->severity);
        self::assertSame('0', $reading->headline);
        self::assertSame('—', $reading->details['operations.queue.oldest']);
    }

    public function testAGrowingQueueIsCountedAndTheFailedOnesSeparately(): void
    {
        self::bootKernel();
        $this->createQueueTable();
        $this->settings()->set(QueueCheck::PENDING, '1', null);

        $this->enqueue('async', 3);
        $this->enqueue('failed', 1);

        $reading = $this->service(QueueCheck::class)->inspect();

        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        self::assertSame('3', $reading->headline);
        self::assertSame('1', $reading->details['operations.queue.failed']);
        self::assertSame('operations.queue.has_failed', $reading->note);
        self::assertNotSame('—', $reading->details['operations.queue.oldest']);
    }

    public function testAQueueBelowTheThresholdStaysQuiet(): void
    {
        self::bootKernel();
        $this->createQueueTable();
        $this->settings()->set(QueueCheck::PENDING, '10', null);
        $this->enqueue('async', 2);

        self::assertSame(FindingSeverity::Normal, $this->service(QueueCheck::class)->inspect()->severity);
    }

    public function testAFailedNotificationIsNamed(): void
    {
        self::bootKernel();
        $this->notification()->failed('Der Empfänger antwortet nicht.', false);
        $this->service(EntityManagerInterface::class)->flush();

        $reading = $this->service(NotificationCheck::class)->inspect();

        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        self::assertSame('operations.notification.undelivered', $reading->note);
    }

    public function testWaitingNotificationsCountAgainstTheirOwnThreshold(): void
    {
        self::bootKernel();
        $this->settings()->set(NotificationCheck::PENDING, '0', null);
        $this->notification();
        $this->service(EntityManagerInterface::class)->flush();

        $reading = $this->service(NotificationCheck::class)->inspect();

        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        // Wartend ist kein Fehlschlag: Der Grund ist ein anderer als bei nicht Zugestelltem.
        self::assertSame('operations.notification.backlog', $reading->note);
        self::assertSame('0', $reading->details['operations.limit']);
    }

    public function testAFailedControlCommandIsCounted(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);
        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];

        $moment = $this->service(ClockInterface::class)->now();
        $group = new ControlCommandGroup($property, ControlOperation::SetTarget, 'Prüfung', $moment);
        $this->service(ControlCommandGroupRepository::class)->save($group);
        $command = new ControlCommand($group, $device, ControlOperation::SetTarget, ['target' => 21.0], $moment);
        $command->begin($moment, null);
        $command->failed('Die Anlage antwortet nicht.', $moment);
        $this->service(ControlCommandRepository::class)->save($command);

        $reading = $this->service(ControlCheck::class)->inspect();

        // Gezählt werden Einzelbefehle: „4 erfolgreich, 1 fehlgeschlagen" ist die Auskunft.
        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        self::assertSame('1', $reading->details['operations.control.failed']);
        self::assertSame('operations.control.failures', $reading->note);
    }

    public function testAFreshBackupStaysUnremarkableEvenWithTheSharpestThreshold(): void
    {
        self::bootKernel();
        $this->service(BackupService::class)->create(BackupScope::WithoutMeasurements);
        $this->settings()->set(BackupCheck::AGE, '1', null);

        // Die Schwelle hat eine Untergrenze von einem Tag; eine Sicherung von eben liegt darunter.
        self::assertSame(FindingSeverity::Normal, $this->service(BackupCheck::class)->inspect()->severity);
    }

    public function testAnOldBackupIsNamedAsOld(): void
    {
        self::bootKernel();

        // Das Alter steht im Namen der Sicherung. Eine aus dem Januar 2020 ist alt, ganz gleich,
        // wann dieser Test läuft — ohne die Uhr anzuhalten.
        file_put_contents($this->backupDirectory().'/sicherung-voll-2020-01-01-000000.zip', 'Abzug');

        $reading = $this->service(BackupCheck::class)->inspect();

        self::assertNotSame(FindingSeverity::Normal, $reading->severity);
        self::assertSame('operations.backup.old', $reading->note);
    }

    public function testAFileThatIsNoBackupIsIgnored(): void
    {
        self::bootKernel();
        file_put_contents($this->backupDirectory().'/zzz-kein-name.zip', 'kein Archiv');

        $reading = $this->service(BackupCheck::class)->inspect();

        // Der Name trägt Umfang und Zeitpunkt; was nicht danach aussieht, zählt nicht.
        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        self::assertSame('operations.backup.none', $reading->note);
    }

    /**
     * Die Tabelle des Doctrine-Transports. In der Prüfstrecke läuft die Warteschlange im
     * Speicher; die Tabelle gibt es deshalb nur, wenn eine Prüfung sie anlegt.
     */
    private function createQueueTable(): void
    {
        $this->database()->executeStatement(
            'CREATE TABLE IF NOT EXISTS '.self::QUEUE_TABLE.' (
                id BIGSERIAL PRIMARY KEY,
                body TEXT NOT NULL,
                headers TEXT NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL
            )',
        );
    }

    private function enqueue(string $queue, int $count): void
    {
        for ($index = 0; $index < $count; ++$index) {
            $this->database()->executeStatement(
                'INSERT INTO '.self::QUEUE_TABLE.' (body, headers, queue_name, created_at, available_at) VALUES (:body, :headers, :queue, now(), now())',
                ['body' => '{}', 'headers' => '{}', 'queue' => $queue],
            );
        }
    }

    private function notification(): Notification
    {
        $property = $this->createProperty('Haus');
        $channel = new NotificationChannel($property, 'Post', NotificationChannelKind::Mail);
        $this->service(NotificationChannelRepository::class)->save($channel);

        $notification = new Notification(
            $property,
            $channel,
            'Betreff',
            'Text',
            'abdruck',
            $this->service(ClockInterface::class)->now(),
        );
        $this->service(NotificationRepository::class)->save($notification);

        return $notification;
    }

    private function backupDirectory(): string
    {
        $directory = \dirname(__DIR__, 4).'/var/test-backups';

        if (!is_dir($directory)) {
            mkdir($directory, 0o770, true);
        }

        return $directory;
    }

    private function settings(): SettingService
    {
        return $this->service(SettingService::class);
    }

    private function database(): Connection
    {
        return $this->service(EntityManagerInterface::class)->getConnection();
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
