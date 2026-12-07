<?php

declare(strict_types=1);

namespace App\Service\Backup;

use App\Enum\BackupScope;
use App\ValueObject\BackupManifest;
use Doctrine\DBAL\Connection;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Legt eine Sicherung an: Datenbank, Einstellungen, archivierte Dokumente, Beschreibung.
 *
 * Eine Sicherung, deren Wiederherstellung nie erprobt wurde, ist keine Sicherung. Deshalb
 * trägt sie die Datensatzzahlen je Tabelle: Nach dem Einspielen lässt sich abzählen, ob
 * angekommen ist, was hineinging.
 *
 * Der Umfang ist wählbar. Zwölf Millionen Messwerte im Jahr sind kein kleiner Anhang;
 * wer vor einem Deployment schnell sichern will, nimmt die Sicherung ohne sie. Die Tabelle
 * bleibt darin, nur ihre Zeilen fehlen — die Beschreibung sagt es.
 *
 * Die Einstellungen stehen in der Datenbank und gehen mit dem Abzug mit. Was nicht
 * mitgeht, ist das Anwendungsgeheimnis: Ohne es bleiben die verschlüsselten Zugangsdaten
 * unlesbar. Die Beschreibungsdatei sagt das ausdrücklich.
 *
 * Ist ein öffentlicher Schlüssel hinterlegt, verlässt die Sicherung das Verzeichnis nur
 * verschlossen. Sie liegt danach dort, wo Sicherungen liegen: auf einem Netzlaufwerk, in
 * einem fremden Speicher, auf einem Band.
 */
#[WithMonologChannel('backup')]
final readonly class BackupService
{
    /** Der Abzug im Archiv. */
    public const string DUMP = 'datenbank.sql';

    /** Die Beschreibungsdatei im Archiv. */
    public const string MANIFEST = 'beschreibung.json';

    /** Das Verzeichnis der archivierten Abrechnungen im Archiv. */
    public const string DOCUMENTS = 'dokumente/';

    public function __construct(
        private DatabaseDump $dump,
        private BackupSeal $seal,
        private Connection $database,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire('%app.backup.directory%')]
        private string $directory,
        #[Autowire('%app.billing_document.directory%')]
        private string $documents,
        #[Autowire('%app.version%')]
        private string $version,
    ) {
    }

    /**
     * Legt eine Sicherung an und gibt ihren Pfad zurück.
     */
    public function create(BackupScope $scope): string
    {
        $moment = $this->clock->now();
        $this->ensureDirectory($this->directory);

        $path = \sprintf('%s/sicherung-%s-%s.zip', $this->directory, $scope->value, $moment->format('Y-m-d-His'));
        $dump = $path.'.sql';

        try {
            $this->dump->write($dump, $scope->withoutData());
            $this->pack($path, $dump, $scope, $moment);
        } finally {
            // Der Abzug neben dem Archiv ist ein Zwischenstand; er hat dort nichts verloren.
            if (is_file($dump)) {
                unlink($dump);
            }
        }

        if ($this->seal->isConfigured()) {
            $path = $this->sealed($path);
        }

        $this->logger->info('Sicherung angelegt: {file} ({scope}).', ['file' => basename($path), 'scope' => $scope->value]);

        return $path;
    }

    /**
     * Verschließt das Archiv. Scheitert das, bleibt keine offene Fassung liegen: Wer einen
     * Schlüssel hinterlegt hat, verlässt sich darauf, dass es keine gibt.
     */
    private function sealed(string $path): string
    {
        $sealed = null;

        try {
            return $sealed = $this->seal->seal($path);
        } finally {
            if (null === $sealed) {
                $this->discardUnsealed($path);
            }
        }
    }

    private function discardUnsealed(string $path): void
    {
        foreach ([$path, $path.BackupSeal::SUFFIX] as $leftover) {
            if (is_file($leftover)) {
                unlink($leftover);
            }
        }
    }

    /**
     * Die vorhandenen Sicherungen, die jüngsten zuerst.
     *
     * @return list<string>
     */
    public function existing(): array
    {
        if (!is_dir($this->directory)) {
            return [];
        }

        $found = glob($this->directory.'/*.zip');
        $sealed = glob($this->directory.'/*.zip'.BackupSeal::SUFFIX);

        if (false === $found || false === $sealed) {
            return [];
        }

        $names = array_map('basename', [...$found, ...$sealed]);
        // Nach dem Zeitstempel und nicht nach dem Namen: Davor steht der Umfang, und der
        // sortierte jede vollständige Sicherung vor jede jüngere ohne Messwerte.
        usort($names, static fn (string $left, string $right): int => strcmp(self::stampOf($right), self::stampOf($left)));

        return $names;
    }

    private static function stampOf(string $name): string
    {
        return 1 === preg_match('/\d{4}-\d{2}-\d{2}-\d{6}/', $name, $found) ? $found[0] : '';
    }

    public function pathOf(string $name): ?string
    {
        // Nur der reine Name: Ein Pfad aus der Anfrage führte sonst irgendwohin.
        $path = $this->directory.'/'.basename($name);

        return is_file($path) ? $path : null;
    }

    public function remove(string $name): void
    {
        $path = $this->pathOf($name);

        if (null !== $path) {
            unlink($path);
            $this->logger->warning('Sicherung entfernt: {file}.', ['file' => basename($path)]);
        }
    }

    /**
     * Packt Abzug, Dokumente und Beschreibung in ein Archiv.
     */
    private function pack(string $path, string $dump, BackupScope $scope, \DateTimeImmutable $moment): void
    {
        $archive = new \ZipArchive();

        if (true !== $archive->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
            throw new \RuntimeException('Das Archiv ließ sich nicht anlegen.');
        }

        $archive->addFile($dump, self::DUMP);
        $checksums = [self::DUMP => $this->checksum($dump)];
        $documents = 0;

        foreach ($this->documentFiles() as $file) {
            $entry = self::DOCUMENTS.basename($file);
            $archive->addFile($file, $entry);
            $checksums[$entry] = $this->checksum($file);
            ++$documents;
        }

        $manifest = new BackupManifest(
            $moment,
            $scope->value,
            $this->version,
            $this->migrations(),
            $this->countsIn($scope),
            $checksums,
            $documents,
        );

        $archive->addFromString(self::MANIFEST, json_encode($manifest->toArray(), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE));
        $archive->close();
    }

    /**
     * Die Datensatzzahlen, die in der Sicherung stecken — nicht die der Datenbank.
     *
     * Eine ausgelassene Tabelle steht mit null da. Ihre Zeilen gehen nicht mit, und beim
     * Einspielen leert der Abzug sie. Stünde hier die heutige Zahl, zeigte die Vorschau einen
     * Bestand, den das Einspielen gerade verwirft.
     *
     * @return array<string, int>
     */
    private function countsIn(BackupScope $scope): array
    {
        $counts = $this->dump->counts();

        foreach ($scope->withoutData() as $qualified) {
            $table = str_contains($qualified, '.') ? substr($qualified, strpos($qualified, '.') + 1) : $qualified;

            if (\array_key_exists($table, $counts)) {
                $counts[$table] = 0;
            }
        }

        return $counts;
    }

    /**
     * Die archivierten Abrechnungen.
     *
     * @return list<string>
     */
    private function documentFiles(): array
    {
        if (!is_dir($this->documents)) {
            return [];
        }

        $found = glob($this->documents.'/*');

        return false === $found ? [] : array_values(array_filter($found, 'is_file'));
    }

    /**
     * Die ausgeführten Wanderungen, älteste zuerst — der Schemastand.
     *
     * Eine frische Datenbank hat die Tabelle noch nicht. Genau dorthin wird eine
     * Sicherung eingespielt, und vorher entsteht eine Sicherung des aktuellen Standes —
     * ohne diese Prüfung scheiterte die Wiederherstellung an einer leeren Datenbank.
     *
     * @return list<string>
     */
    private function migrations(): array
    {
        if (!\in_array('doctrine_migration_versions', $this->dump->tables(), true)) {
            return [];
        }

        /** @var list<string> $versions */
        $versions = $this->database->fetchFirstColumn('SELECT version FROM doctrine_migration_versions ORDER BY version');

        return $versions;
    }

    private function checksum(string $path): string
    {
        $hash = hash_file('sha256', $path);

        if (false === $hash) {
            throw new \RuntimeException('Eine Datei der Sicherung ließ sich nicht lesen.');
        }

        return $hash;
    }

    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0o770, true) && !is_dir($path)) {
            throw new \RuntimeException('Das Sicherungsverzeichnis ließ sich nicht anlegen.');
        }
    }
}
