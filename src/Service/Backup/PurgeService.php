<?php

declare(strict_types=1);

namespace App\Service\Backup;

use Doctrine\DBAL\Connection;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Löscht alle Fachdaten — bis auf das, was den Weg zurück offenhält.
 *
 * Die Daten gehören dem Betreiber, und dazu gehört, sie loszuwerden: Sie sind vollständig
 * exportierbar und vollständig löschbar.
 *
 * Konten und Änderungsprotokoll bleiben. Ohne Konto käme niemand mehr hinein, und ein
 * Protokoll, das die eigene Löschung nicht überlebt, ist keines: Gerade dieser Eintrag muss
 * nachlesbar bleiben.
 *
 * Gefunden und nicht aufgezählt. Eine Liste der Tabellen im Programm vergisst die, die
 * jemand nächste Woche anlegt — und dann bliebe nach der Löschung etwas stehen, ohne dass es
 * jemand merkt.
 */
#[WithMonologChannel('backup')]
final readonly class PurgeService
{
    /**
     * Was stehen bleibt: die Konten mit ihren Anmeldewegen und das Änderungsprotokoll.
     */
    private const array KEEP = [
        'app_user',
        'app_passkey',
        'app_audit_log',
    ];

    public function __construct(
        private Connection $database,
        private DatabaseDump $dump,
        private LoggerInterface $logger,
        #[Autowire('%app.billing_document.directory%')]
        private string $documents,
        #[Autowire('%app.export.directory%')]
        private string $exports,
    ) {
    }

    /**
     * Die Tabellen, die geleert würden — für die Vorschau.
     *
     * @return array<string, int>
     */
    public function preview(): array
    {
        $counts = [];

        foreach ($this->tables() as $table) {
            $counts[$table] = (int) $this->database->fetchOne('SELECT COUNT(*) FROM '.DatabaseDump::quote($table));
        }

        return $counts;
    }

    /**
     * Leert alle Fachdaten.
     *
     * In einem Zug und mit `CASCADE`. Nacheinander gelöscht scheiterte jede Tabelle an
     * einem Fremdschlüssel der nächsten; die Reihenfolge von Hand zu pflegen wäre eine
     * zweite Liste, die veraltet.
     *
     * @return array<string, int> was vorher darin stand
     */
    public function purge(): array
    {
        $before = $this->preview();
        $tables = array_keys($before);

        if ([] === $tables) {
            return [];
        }

        $quoted = implode(', ', array_map(DatabaseDump::quote(...), $tables));
        $this->database->executeStatement('TRUNCATE TABLE '.$quoted.' RESTART IDENTITY CASCADE');

        $files = $this->removeFiles($this->documents) + $this->removeFiles($this->exports);

        $this->logger->warning('Alle Fachdaten gelöscht: {tables} Tabellen, {rows} Zeilen, {files} Dateien.', [
            'tables' => \count($tables),
            'rows' => array_sum($before),
            'files' => $files,
        ]);

        return $before;
    }

    /**
     * Die archivierten Abrechnungen und fertigen Ausgaben. Ohne ihre Zeilen wären sie nicht
     * mehr erreichbar und lägen mit allen Angaben weiter auf der Platte.
     */
    private function removeFiles(string $directory): int
    {
        $found = glob($directory.'/*');
        $files = false === $found ? [] : array_filter($found, 'is_file');

        foreach ($files as $file) {
            unlink($file);
        }

        return \count($files);
    }

    /**
     * Die Tabellen der Anwendung ohne die, die bleiben.
     *
     * @return list<string>
     */
    private function tables(): array
    {
        return array_values(array_filter(
            $this->dump->tables(),
            static fn (string $table): bool => str_starts_with($table, 'app_') && !\in_array($table, self::KEEP, true),
        ));
    }
}
