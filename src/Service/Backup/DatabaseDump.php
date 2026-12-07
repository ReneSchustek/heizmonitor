<?php

declare(strict_types=1);

namespace App\Service\Backup;

use Doctrine\DBAL\Connection;
use Symfony\Component\Process\Process;

/**
 * Der Abzug der Datenbank — über `pg_dump` und nicht über einen selbst gebauten Weg.
 *
 * Ein selbst geschriebener Abzug ist genau so vollständig wie der Tag, an dem er
 * geschrieben wurde. Er kennt keine Sequenzen, keine Fremdschlüsselreihenfolge, keine
 * Erweiterungen — und man merkt es beim Wiederherstellen. `pg_dump` gehört zur Datenbank und
 * wird mit ihr gepflegt.
 *
 * Das Kennwort geht über die Umgebung. Auf der Befehlszeile stünde es in der
 * Prozessliste, die jeder Benutzer des Rechners lesen kann.
 *
 * Die Zugangsdaten kommen aus der Verbindung. Eine zweite Stelle, an der sie stünden,
 * liefe nach der ersten Änderung auseinander.
 */
final readonly class DatabaseDump
{
    /**
     * Wie lange ein Abzug oder ein Einspielen laufen darf, in Sekunden.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int TIMEOUT = 3600;

    public function __construct(
        private Connection $database,
    ) {
    }

    /**
     * Schreibt einen Abzug in die genannte Datei.
     *
     * `--clean --if-exists`, damit das Einspielen überschreiben kann. Ohne die beiden
     * scheiterte jede Wiederherstellung an bereits vorhandenen Tabellen.
     *
     * @param list<string> $withoutData Tabellen, deren Zeilen nicht mitgehen
     */
    public function write(string $path, array $withoutData = []): void
    {
        $arguments = ['pg_dump', '--no-owner', '--no-privileges', '--clean', '--if-exists', '--file='.$path];

        foreach ($withoutData as $table) {
            $arguments[] = '--exclude-table-data='.$table;
        }

        $this->run([...$arguments, ...$this->target()]);
    }

    /**
     * Spielt einen Abzug ein.
     *
     * `--single-transaction`, damit ein Fehlschlag nichts halb Eingespieltes hinterlässt.
     * Eine halb wiederhergestellte Datenbank ist schlimmer als eine, die noch die alten
     * Daten hat: Man sieht es ihr nicht an.
     *
     * @param list<string> $replacing Tabellen, die in derselben Transaktion vorher fallen
     */
    public function read(string $path, array $replacing = []): void
    {
        $arguments = ['psql', '--quiet', '--single-transaction', '--set=ON_ERROR_STOP=1'];

        if ([] !== $replacing) {
            $arguments[] = '--command=DROP TABLE IF EXISTS '.implode(', ', array_map(self::quote(...), $replacing)).' CASCADE';
        }

        $this->run([...$arguments, '--file='.$path, ...$this->target()]);
    }

    /**
     * Die Datensatzzahlen je Tabelle — die Probe der Wiederherstellung.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $counts = [];

        foreach ($this->tables() as $table) {
            $counts[$table] = (int) $this->database->fetchOne('SELECT COUNT(*) FROM '.self::quote($table));
        }

        return $counts;
    }

    /**
     * Die Tabellen der Anwendung, alphabetisch.
     *
     * Gefunden und nicht aufgezählt. Eine Liste im Programm vergisst die Tabelle, die
     * jemand nächste Woche anlegt — und niemand merkt es, bis sie in einer Sicherung fehlt.
     *
     * @return list<string>
     */
    public function tables(): array
    {
        /** @var list<string> $tables */
        $tables = $this->database->fetchFirstColumn(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = 'public' AND table_type = 'BASE TABLE'
             ORDER BY table_name",
        );

        return $tables;
    }

    /**
     * Wohin sich das Werkzeug verbindet — und mit welchem Kennwort.
     *
     * @return list<string>
     */
    private function target(): array
    {
        $parameters = $this->database->getParams();

        return [
            '--host='.($parameters['host'] ?? 'localhost'),
            '--port='.(string) ($parameters['port'] ?? 5432),
            '--username='.($parameters['user'] ?? ''),
            '--dbname='.($parameters['dbname'] ?? ''),
        ];
    }

    /**
     * @param list<string> $arguments
     */
    private function run(array $arguments): void
    {
        $parameters = $this->database->getParams();
        $process = new Process($arguments, null, ['PGPASSWORD' => (string) ($parameters['password'] ?? '')]);
        $process->setTimeout(self::TIMEOUT);
        $process->run();

        if (!$process->isSuccessful()) {
            // Ohne die Befehlszeile: In ihr stehen Benutzername und Pfade.
            // Die 400 Zeichen sind ein Richtwert, nicht gemessen.
            throw new \RuntimeException(mb_substr(trim($process->getErrorOutput()), 0, 400));
        }
    }

    /**
     * Ein Tabellenname in Anführungszeichen — ein Name aus der Datenbank geht sonst als
     * Zeichenkette in eine Abfrage.
     */
    public static function quote(string $table): string
    {
        return '"'.str_replace('"', '""', $table).'"';
    }
}
