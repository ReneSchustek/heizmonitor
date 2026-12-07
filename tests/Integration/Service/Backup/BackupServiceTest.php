<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Backup;

use App\Enum\BackupScope;
use App\Service\Backup\BackupService;
use App\Service\Backup\PurgeService;
use App\Service\Backup\RestoreService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\EmptiesGeneratedFiles;
use App\ValueObject\BackupManifest;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Sicherung, Prüfung einer Sicherung und vollständige Löschung.
 *
 * Eine Sicherung, deren Wiederherstellung nie erprobt wurde, ist keine Sicherung. Das
 * Einspielen selbst wird gegen eine getrennte Datenbank erprobt und nicht hier: Ein
 * `psql`-Lauf mitten in der Prüfstrecke risse ihr die Tabellen unter den Füßen weg. Geprüft
 * wird hier alles, was davor kommt — und genau daran scheitert eine verfälschte Sicherung.
 *
 * Die Beschreibungsdatei ist die Probe. Sie nennt Zeitpunkt, Umfang, Fassung,
 * Datensatzzahlen und Prüfsummen; ohne sie wäre eine Sicherung ein Haufen Bytes.
 */
final class BackupServiceTest extends KernelTestCase
{
    use CreatesStructure;
    use EmptiesGeneratedFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyGeneratedFiles();
    }

    public function testABackupCarriesDumpAndManifest(): void
    {
        self::bootKernel();

        $path = $this->backups()->create(BackupScope::Full);
        $archive = $this->open($path);

        self::assertNotFalse($archive->getFromName(BackupService::DUMP));
        self::assertNotFalse($archive->getFromName(BackupService::MANIFEST));
        $archive->close();
    }

    public function testTheManifestNamesEverythingOneNeedsToJudgeIt(): void
    {
        self::bootKernel();
        $manifest = $this->manifestOf($this->backups()->create(BackupScope::Full));

        self::assertSame('voll', $manifest->scope);
        self::assertSame('0.1.0', $manifest->version);
        self::assertNotSame('', $manifest->schema());
        self::assertArrayHasKey('app_property', $manifest->counts);
        self::assertArrayHasKey(BackupService::DUMP, $manifest->checksums);
        // Der Vermerk über das, was fehlt: Ohne den Schlüssel bleiben Zugangsdaten unlesbar.
        self::assertStringContainsString('Schlüssel', $manifest->note);
    }

    public function testTheScopeWithoutMeasurementsIsMarkedAsSuch(): void
    {
        self::bootKernel();
        $manifest = $this->manifestOf($this->backups()->create(BackupScope::WithoutMeasurements));

        self::assertSame('ohne-messwerte', $manifest->scope);
        // Die Tabelle bleibt im Abzug, nur ihre Zeilen fehlen, und das steht in der
        // Beschreibung. Die tatsächliche Zeilenzahl verspräche einen Bestand, den das
        // Einspielen leert.
        self::assertSame(0, $manifest->counts['app_measurement'] ?? null);
    }

    public function testABackupIsListedFoundAndRemoved(): void
    {
        self::bootKernel();
        $name = basename($this->backups()->create(BackupScope::WithoutMeasurements));

        self::assertContains($name, $this->backups()->existing());
        self::assertNotNull($this->backups()->pathOf($name));

        $this->backups()->remove($name);

        self::assertNotContains($name, $this->backups()->existing());
        self::assertNull($this->backups()->pathOf($name));
    }

    public function testTheListIsOrderedByTimeAndNotByScope(): void
    {
        self::bootKernel();
        $directory = $this->directory('app.backup.directory');
        $this->backups()->create(BackupScope::WithoutMeasurements);
        $older = $directory.'/sicherung-voll-2000-01-01-000000.zip';
        $newer = $directory.'/sicherung-ohne-messwerte-2099-01-01-000000.zip';
        touch($older);
        touch($newer);

        $listed = $this->backups()->existing();
        unlink($older);
        unlink($newer);

        self::assertSame(basename($newer), $listed[0]);
        self::assertSame(basename($older), $listed[\count($listed) - 1]);
    }

    public function testAFileThatIsNotThereIsNoFailure(): void
    {
        self::bootKernel();

        self::assertNull($this->backups()->pathOf('gibtsnicht.zip'));
        $this->backups()->remove('gibtsnicht.zip');
    }

    public function testAGoodBackupPassesTheCheck(): void
    {
        self::bootKernel();
        $preview = $this->restore()->inspect($this->backups()->create(BackupScope::WithoutMeasurements));

        self::assertTrue($preview->isPossible());
        self::assertNotSame([], $preview->rows());
    }

    public function testATamperedBackupIsRefused(): void
    {
        self::bootKernel();
        $path = $this->backups()->create(BackupScope::WithoutMeasurements);

        // Ein verändertes Archiv: Die Prüfsumme in der Beschreibung passt nicht mehr.
        $archive = $this->open($path);
        $archive->addFromString(BackupService::DUMP, '-- hier stand einmal ein Abzug');
        $archive->close();

        $preview = $this->restore()->inspect($path);

        self::assertFalse($preview->isPossible());
        self::assertSame('restore.refused.checksum', $preview->refusal);
    }

    public function testABackupFromANewerVersionIsRefused(): void
    {
        self::bootKernel();
        $path = $this->backups()->create(BackupScope::WithoutMeasurements);
        $this->rewriteManifest($path, static function (array $data): array {
            $data['migrations'][] = 'DoctrineMigrations\\Version29990101000000';

            return $data;
        });

        $preview = $this->restore()->inspect($path);

        self::assertFalse($preview->isPossible());
        self::assertSame('restore.refused.newer', $preview->refusal);
    }

    public function testAnArchiveWithoutAManifestIsRefused(): void
    {
        self::bootKernel();
        $path = $this->backups()->create(BackupScope::WithoutMeasurements);

        $archive = $this->open($path);
        $archive->deleteName(BackupService::MANIFEST);
        $archive->close();

        self::assertSame('restore.refused.no_manifest', $this->restore()->inspect($path)->refusal);
    }

    public function testAnArchiveWithoutADumpIsRefused(): void
    {
        self::bootKernel();
        $path = $this->backups()->create(BackupScope::WithoutMeasurements);
        $this->rewriteManifest($path, static function (array $data): array {
            unset($data['checksums']);

            return $data;
        });

        $archive = $this->open($path);
        $archive->deleteName(BackupService::DUMP);
        $archive->close();

        self::assertSame('restore.refused.no_dump', $this->restore()->inspect($path)->refusal);
    }

    public function testSomethingThatIsNoArchiveIsRefused(): void
    {
        self::bootKernel();
        $path = sys_get_temp_dir().'/keine-sicherung.zip';
        file_put_contents($path, 'kein Archiv');

        self::assertSame('restore.refused.unreadable', $this->restore()->inspect($path)->refusal);

        unlink($path);
    }

    public function testThePurgeEmptiesTheBusinessDataAndKeepsTheAccounts(): void
    {
        self::bootKernel();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');

        $before = $this->purge()->preview();
        self::assertGreaterThan(0, $before['app_room'] ?? 0);
        // Konten und Protokoll stehen gar nicht erst auf der Liste.
        self::assertArrayNotHasKey('app_user', $before);
        self::assertArrayNotHasKey('app_audit_log', $before);

        $removed = $this->purge()->purge();

        self::assertSame($before, $removed);
        self::assertSame(0, $this->purge()->preview()['app_room'] ?? -1);
    }

    public function testThePurgeAlsoRemovesTheArchivedDocuments(): void
    {
        self::bootKernel();
        $this->createProperty('Haus');
        $directory = $this->directory('app.billing_document.directory');

        if (!is_dir($directory)) {
            mkdir($directory, 0o770, true);
        }

        file_put_contents($directory.'/abrechnung.pdf', '%PDF-1.4');

        $this->purge()->purge();

        self::assertFileDoesNotExist($directory.'/abrechnung.pdf');
    }

    private function directory(string $parameter): string
    {
        $directory = static::getContainer()->getParameter($parameter);
        self::assertIsString($directory);

        return $directory;
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function rewriteManifest(string $path, callable $change): void
    {
        $archive = $this->open($path);
        $data = json_decode((string) $archive->getFromName(BackupService::MANIFEST), true, 8, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        $archive->addFromString(BackupService::MANIFEST, json_encode($change($data), \JSON_THROW_ON_ERROR));
        $archive->close();
    }

    private function manifestOf(string $path): BackupManifest
    {
        $archive = $this->open($path);
        $data = json_decode((string) $archive->getFromName(BackupService::MANIFEST), true, 8, \JSON_THROW_ON_ERROR);
        $archive->close();

        self::assertIsArray($data);

        return BackupManifest::fromArray($data);
    }

    private function open(string $path): \ZipArchive
    {
        $archive = new \ZipArchive();
        self::assertTrue($archive->open($path));

        return $archive;
    }

    private function backups(): BackupService
    {
        return $this->service(BackupService::class);
    }

    private function restore(): RestoreService
    {
        return $this->service(RestoreService::class);
    }

    private function purge(): PurgeService
    {
        return $this->service(PurgeService::class);
    }
}
