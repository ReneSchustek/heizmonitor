<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Enum\BackupScope;
use App\Repository\RoomRepository;
use App\Service\Backup\BackupSeal;
use App\Service\Backup\BackupService;
use App\Service\Backup\RestoreService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\EmptiesGeneratedFiles;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Sichern, Einspielen und Löschen von der Konsole.
 *
 * Die Konsole ist der Weg, der ohne Oberfläche auskommt. Man braucht ihn, wenn die
 * Anwendung nicht mehr startet, wenn ein Deployment ansteht oder wenn ein nächtlicher Lauf
 * die Sicherung anlegt.
 *
 * Zwei Bestätigungen vor dem Verlust. Ohne `--confirm` geschieht nichts, und wo es ein
 * Objekt gibt, muss sein Name abgeschrieben werden.
 *
 * Das Einspielen selbst steht hier nicht: Ein `psql`-Lauf mitten in der Prüfstrecke risse
 * ihr die Tabellen unter den Füßen weg. Es ist gegen eine getrennte Datenbank erprobt.
 */
final class BackupCommandsTest extends KernelTestCase
{
    use CreatesStructure;
    use EmptiesGeneratedFiles;

    /** @var list<string> */
    private array $keys = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyGeneratedFiles();
    }

    protected function tearDown(): void
    {
        foreach ($this->keys as $key) {
            if (is_file($key)) {
                unlink($key);
            }
        }

        parent::tearDown();
    }

    public function testTheBackupCommandWritesAFullArchive(): void
    {
        self::bootKernel();

        $tester = $this->console('app:backup', []);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('voll', $tester->getDisplay());
        self::assertCount(1, $this->backups()->existing());
    }

    public function testTheBackupCommandCanLeaveTheMeasurementsOut(): void
    {
        self::bootKernel();

        $tester = $this->console('app:backup', ['--without-measurements' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('ohne-messwerte', $tester->getDisplay());
    }

    public function testTheRestoreCommandSaysSoWhenTheFileIsNotThere(): void
    {
        self::bootKernel();

        $tester = $this->console('app:restore', ['file' => '/gibt/es/nicht.zip']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Datei gibt es nicht', $tester->getDisplay());
    }

    public function testTheRestoreCommandRefusesSomethingThatIsNoBackup(): void
    {
        self::bootKernel();
        $path = sys_get_temp_dir().'/keine-sicherung.zip';
        file_put_contents($path, 'kein Archiv');

        $tester = $this->console('app:restore', ['file' => $path]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('nicht als Archiv öffnen', $tester->getDisplay());

        unlink($path);
    }

    public function testTheRestoreCommandShowsBothNumbersAndStopsOnNo(): void
    {
        self::bootKernel();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');
        $path = $this->backups()->create(BackupScope::WithoutMeasurements);

        $tester = $this->console('app:restore', ['file' => $path], ['no']);

        // Der Stand jetzt und der Stand danach, nebeneinander — und danach nichts.
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('app_room', $tester->getDisplay());
        self::assertStringContainsString('Abgebrochen', $tester->getDisplay());
        self::assertCount(1, $this->service(RoomRepository::class)->findAll());
    }

    public function testThePurgeCommandCountsAndDeletesNothingWithoutConfirmation(): void
    {
        self::bootKernel();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');

        $tester = $this->console('app:purge', []);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('app_room', $tester->getDisplay());
        self::assertStringContainsString('Ohne --confirm', $tester->getDisplay());
        self::assertCount(1, $this->service(RoomRepository::class)->findAll());
    }

    public function testThePurgeCommandStopsWhenTheNameIsWrong(): void
    {
        self::bootKernel();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');

        $tester = $this->console('app:purge', ['--confirm' => true], ['Falscher Name']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Name stimmt nicht', $tester->getDisplay());
        self::assertCount(1, $this->service(RoomRepository::class)->findAll());
    }

    public function testThePurgeCommandEmptiesEverythingWithTheRightName(): void
    {
        self::bootKernel();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');

        $tester = $this->console('app:purge', ['--confirm' => true], ['Haus']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Zeilen in', $tester->getDisplay());
        self::assertSame([], $this->service(RoomRepository::class)->findAll());
    }

    public function testWithoutAnObjectThereIsNothingToWriteDown(): void
    {
        self::bootKernel();

        // Ohne Objekt gibt es keinen Namen abzuschreiben; die erste Bestätigung genügt.
        $tester = $this->console('app:purge', ['--confirm' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Zeilen in', $tester->getDisplay());
    }

    public function testTheKeyCommandWritesTheSecretPartAndNamesThePublicOne(): void
    {
        self::bootKernel();
        $file = $this->keyFile();

        $tester = $this->console('app:backup:key', ['file' => $file]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertFileExists($file);
        self::assertStringContainsString('BACKUP_PUBLIC_KEY=', $tester->getDisplay());
        // Der geheime Teil steht in der Datei und nicht auf dem Bildschirm.
        self::assertStringNotContainsString((string) file_get_contents($file), $tester->getDisplay());
    }

    public function testAnExistingKeyIsNotOverwritten(): void
    {
        self::bootKernel();
        $file = $this->keyFile();
        file_put_contents($file, 'ein vorhandener Schlüssel');

        $tester = $this->console('app:backup:key', ['file' => $file]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame('ein vorhandener Schlüssel', (string) file_get_contents($file));
    }

    public function testASealedBackupNeedsItsKey(): void
    {
        self::bootKernel();
        $sealed = $this->sealed();

        $tester = $this->console('app:restore', ['file' => $sealed]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('verschlossen', $tester->getDisplay());
    }

    public function testASealedBackupDoesNotYieldToTheWrongKey(): void
    {
        self::bootKernel();
        $sealed = $this->sealed();
        $stranger = $this->keyFile();
        (new BackupSeal())->createKeyPair($stranger);

        $tester = $this->console('app:restore', ['file' => $sealed, '--key' => $stranger]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('öffnet die Sicherung nicht', $tester->getDisplay());
    }

    public function testAFailedOpeningLeavesNoUnsealedCopyBehind(): void
    {
        self::bootKernel();
        $sealed = $this->sealed();
        $stranger = $this->keyFile();
        (new BackupSeal())->createKeyPair($stranger);
        $before = glob(sys_get_temp_dir().'/heizmonitor-*');

        $this->console('app:restore', ['file' => $sealed, '--key' => $stranger]);

        self::assertSame($before, glob(sys_get_temp_dir().'/heizmonitor-*'));
    }

    public function testTheWebPageDoesNotOpenASealedBackup(): void
    {
        self::bootKernel();

        // Der Schlüssel gehört nicht auf diesen Rechner — also auch nicht in die Oberfläche.
        $preview = $this->service(RestoreService::class)->inspect($this->sealed());

        self::assertFalse($preview->isPossible());
        self::assertSame('restore.refused.sealed', $preview->refusal);
    }

    /**
     * Eine verschlossene Sicherung samt weggeworfenem Schlüssel.
     */
    private function sealed(): string
    {
        $key = $this->keyFile();
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($key));

        return $seal->seal($this->backups()->create(BackupScope::WithoutMeasurements));
    }

    private function keyFile(): string
    {
        $file = sys_get_temp_dir().'/heizmonitor-'.uniqid().'-key';
        $this->keys[] = $file;

        return $file;
    }

    /**
     * @param array<string, bool|string> $input
     * @param list<string>               $answers
     */
    private function console(string $name, array $input, array $answers = []): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find($name));
        $tester->setInputs($answers);
        $tester->execute($input);

        return $tester;
    }

    private function backups(): BackupService
    {
        return $this->service(BackupService::class);
    }
}
