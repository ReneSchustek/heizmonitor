<?php

declare(strict_types=1);

namespace App\Service\Backup;

use App\Enum\BackupScope;
use App\ValueObject\BackupManifest;
use App\ValueObject\RestorePreview;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Prüft eine Sicherung und spielt sie ein.
 *
 * Erst prüfen, dann zeigen, dann fragen, dann einspielen. Vier Schritte, und keiner
 * lässt sich überspringen: Eine Wiederherstellung überschreibt alles, was da ist.
 *
 * Eine manipulierte Sicherung wird an der Prüfsumme erkannt. Sie einzuspielen hieße,
 * einer Datei zu vertrauen, die unterwegs verändert wurde — und danach stünde in der
 * Datenbank, was jemand hineingeschrieben hat.
 *
 * Eine Sicherung aus einer neueren Fassung wird abgelehnt, nicht versucht. Ein Abzug aus
 * einem Schema, das diese Anwendung nicht kennt, läuft entweder auf einen Fehler mitten im
 * Einspielen oder — schlimmer — durch, und danach passt der Code nicht zum Schema.
 *
 * Vor dem Überschreiben entsteht eine Sicherung des aktuellen Standes. Wer die falsche
 * Datei erwischt hat, soll zurückkönnen.
 *
 * Eine verschlossene Sicherung wird hier nicht geöffnet. Der Schlüssel dazu gehört nicht
 * auf diesen Rechner; sie wird an der Konsole geöffnet, wo er mitgegeben werden kann.
 */
#[WithMonologChannel('backup')]
final readonly class RestoreService
{
    public function __construct(
        private BackupService $backups,
        private DatabaseDump $dump,
        private LoggerInterface $logger,
        #[Autowire('%app.billing_document.directory%')]
        private string $documents,
        #[Autowire('%kernel.project_dir%/migrations')]
        private string $migrations,
    ) {
    }

    /**
     * Was beim Einspielen geschähe — oder warum nicht.
     */
    public function inspect(string $path): RestorePreview
    {
        if (BackupSeal::isSealed($path)) {
            return RestorePreview::refused('restore.refused.sealed');
        }

        $archive = new \ZipArchive();

        if (true !== $archive->open($path)) {
            return RestorePreview::refused('restore.refused.unreadable');
        }

        try {
            $manifest = $this->manifestOf($archive);

            if (!$manifest instanceof BackupManifest) {
                return RestorePreview::refused('restore.refused.no_manifest');
            }

            $refusal = $this->refusalFor($archive, $manifest);

            return null === $refusal
                ? RestorePreview::of($manifest, $this->dump->counts())
                : RestorePreview::refused($refusal, $manifest);
        } finally {
            $archive->close();
        }
    }

    /**
     * Ob nach dem Einspielen noch Wanderungen laufen müssen, weil das Archiv älter ist.
     */
    public function needsMigration(BackupManifest $manifest): bool
    {
        return [] !== array_diff($this->availableMigrations(), $manifest->migrations);
    }

    /**
     * Spielt die Sicherung ein. Gibt zurück, was danach in den Tabellen steht.
     *
     * @return array<string, int>
     */
    public function restore(string $path): array
    {
        $preview = $this->inspect($path);

        if (!$preview->isPossible()) {
            throw new \RuntimeException($preview->refusal ?? 'restore.refused.unreadable');
        }

        // Erst die Rückfahrkarte, dann das Überschreiben.
        $safety = $this->backups->create(BackupScope::Full);
        $this->logger->info('Sicherung des aktuellen Standes vor der Wiederherstellung: {file}.', ['file' => basename($safety)]);

        $archive = new \ZipArchive();

        if (true !== $archive->open($path)) {
            throw new \RuntimeException('restore.refused.unreadable');
        }

        try {
            $this->apply($archive);
        } finally {
            $archive->close();
        }

        $counts = $this->dump->counts();
        $this->logger->info('Sicherung {file} eingespielt.', ['file' => basename($path)]);

        return $counts;
    }

    /**
     * Spielt Dokumente und Abzug ein.
     *
     * Die Dokumente zuerst: Sie ergänzen nur Fehlendes. Scheitert ihr Zurücklegen, ist die
     * Datenbank noch unberührt.
     */
    private function apply(\ZipArchive $archive): void
    {
        $this->unpackDocuments($archive);

        $dump = tempnam(sys_get_temp_dir(), 'heizmonitor-');

        if (false === $dump) {
            throw new \RuntimeException('Für den Abzug ließ sich keine Datei anlegen.');
        }

        try {
            $this->extract($archive, BackupService::DUMP, $dump);
            // Auch Tabellen, die das Archiv noch nicht kennt, müssen weichen: Sonst
            // scheiterte die nachfolgende Wanderung an einer, die schon da ist.
            $this->dump->read($dump, $this->dump->tables());
        } finally {
            unlink($dump);
        }
    }

    /**
     * Legt die archivierten Abrechnungen zurück.
     *
     * Vorhandene werden nicht angerührt. Der Dateiname trägt eine Prüfsumme; eine Datei
     * gleichen Namens ist dieselbe Datei.
     */
    private function unpackDocuments(\ZipArchive $archive): void
    {
        if (!is_dir($this->documents) && !mkdir($this->documents, 0o770, true) && !is_dir($this->documents)) {
            throw new \RuntimeException('Das Dokumentenverzeichnis ließ sich nicht anlegen.');
        }

        for ($index = 0; $index < $archive->numFiles; ++$index) {
            $name = (string) $archive->getNameIndex($index);

            if (!str_starts_with($name, BackupService::DOCUMENTS) || str_ends_with($name, '/')) {
                continue;
            }

            $target = $this->documents.'/'.basename($name);

            if (!is_file($target)) {
                $this->extract($archive, $name, $target);
            }
        }
    }

    /**
     * Schreibt einen Eintrag im Strom auf die Platte. Ein Abzug mit Millionen Messwerten passt
     * nicht in den Arbeitsspeicher.
     */
    private function extract(\ZipArchive $archive, string $name, string $target): void
    {
        $source = $archive->getStream($name);
        $sink = false === $source ? false : fopen($target, 'wb');

        if (false === $source || false === $sink) {
            throw new \RuntimeException('restore.refused.unreadable');
        }

        try {
            stream_copy_to_stream($source, $sink);
        } finally {
            fclose($source);
            fclose($sink);
        }
    }

    private function manifestOf(\ZipArchive $archive): ?BackupManifest
    {
        $raw = $archive->getFromName(BackupService::MANIFEST);

        if (false === $raw) {
            return null;
        }

        try {
            // Die Tiefe 8 ist ein Richtwert, nicht gemessen.
            $data = json_decode($raw, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($data) ? BackupManifest::fromArray($data) : null;
    }

    /**
     * Der Grund, warum nicht eingespielt wird — oder nichts.
     */
    private function refusalFor(\ZipArchive $archive, BackupManifest $manifest): ?string
    {
        if (false === $archive->locateName(BackupService::DUMP)) {
            return 'restore.refused.no_dump';
        }

        if (!$this->checksumsMatch($archive, $manifest)) {
            return 'restore.refused.checksum';
        }

        return $this->isNewer($manifest) ? 'restore.refused.newer' : null;
    }

    /**
     * Ob jede Datei im Archiv noch die Prüfsumme aus der Beschreibung hat.
     */
    private function checksumsMatch(\ZipArchive $archive, BackupManifest $manifest): bool
    {
        foreach ($manifest->checksums as $name => $expected) {
            $actual = $this->checksumOf($archive, $name);

            if (null === $actual || !hash_equals($expected, $actual)) {
                return false;
            }
        }

        return true;
    }

    private function checksumOf(\ZipArchive $archive, string $name): ?string
    {
        $stream = $archive->getStream($name);

        if (false === $stream) {
            return null;
        }

        $context = hash_init('sha256');

        try {
            hash_update_stream($context, $stream);
        } finally {
            fclose($stream);
        }

        return hash_final($context);
    }

    /**
     * Ob die Sicherung aus einem Schema stammt, das diese Anwendung nicht kennt.
     *
     * Verglichen wird über die Wanderungen und nicht über eine Fassungsnummer. Die
     * Nummern sind Zeitstempel; eine Wanderung, die es hier nicht gibt, ist eine aus der
     * Zukunft.
     */
    private function isNewer(BackupManifest $manifest): bool
    {
        $known = $this->availableMigrations();

        foreach ($manifest->migrations as $version) {
            if (!\in_array($version, $known, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Die Wanderungen, die diese Anwendung mitbringt.
     *
     * Gezählt wird, was auf der Platte liegt, und nicht, was schon gelaufen ist. Eine
     * Wanderung, die es hier gibt und die nur noch nicht lief, ist kein Grund zur Absage —
     * sie läuft nach dem Einspielen.
     *
     * @return list<string>
     */
    private function availableMigrations(): array
    {
        $files = glob($this->migrations.'/Version*.php');

        if (false === $files) {
            return [];
        }

        return array_map(
            static fn (string $file): string => 'DoctrineMigrations\\'.basename($file, '.php'),
            $files,
        );
    }
}
