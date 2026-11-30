<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\Service\SettingService;
use App\ValueObject\OperationReading;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\Migrations\DependencyFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ob die Datenbank antwortet, wie schnell, wie groß sie ist und ob das Schema passt.
 *
 * Eine echte Abfrage und kein Ping. Eine bestehende Verbindung sagt nichts darüber, ob
 * die Datenbank noch Anweisungen annimmt.
 *
 * Eine ausstehende Wanderung ist ein Fehler und keine Warnung. Code und Schema müssen
 * zusammenpassen; laufen sie auseinander, bricht die Anwendung an der nächsten Stelle, die
 * eine neue Spalte erwartet — und niemand verbindet den Fehler mit dem vergessenen Lauf.
 */
final readonly class DatabaseCheck implements OperationCheck
{
    /** Die Schwelle der Antwortzeit in Millisekunden. */
    public const string RESPONSE = 'operations.database_response_ms';

    public function __construct(
        private Connection $database,
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private DependencyFactory $migrations,
        private SettingService $settings,
    ) {
    }

    public function key(): string
    {
        return 'database';
    }

    public function position(): int
    {
        return 10;
    }

    public function inspect(): OperationReading
    {
        $started = microtime(true);

        try {
            $this->database->executeQuery('SELECT 1');
        } catch (DbalException) {
            return new OperationReading($this->key(), FindingSeverity::Critical, '—', [], 'operations.database.unreachable');
        }

        $milliseconds = (int) round((microtime(true) - $started) * 1000);
        $pending = $this->pending();

        $details = [
            'operations.database.size' => $this->size(),
            'operations.database.pending' => (string) $pending,
        ];
        $note = $pending > 0 ? 'operations.database.migrate' : null;
        $limit = $this->settings->getInt(self::RESPONSE);

        if (null === $note && $milliseconds > $limit) {
            $note = 'operations.database.slow';
            $details['operations.limit'] = \sprintf('%d ms', $limit);
        }

        return new OperationReading(
            $this->key(),
            $this->severityOf($milliseconds, $pending),
            \sprintf('%d ms', $milliseconds),
            $details,
            $note,
        );
    }

    private function severityOf(int $milliseconds, int $pending): FindingSeverity
    {
        if ($pending > 0) {
            return FindingSeverity::Critical;
        }

        return $milliseconds > $this->settings->getInt(self::RESPONSE)
            ? FindingSeverity::Remarkable
            : FindingSeverity::Normal;
    }

    /**
     * Wie viele Wanderungen bereitliegen, aber noch nicht gelaufen sind.
     */
    private function pending(): int
    {
        $available = $this->migrations->getMigrationRepository()->getMigrations()->getItems();
        $executed = $this->migrations->getMetadataStorage()->getExecutedMigrations();

        $open = array_filter(
            $available,
            static fn (object $migration): bool => !$executed->hasMigration($migration->getVersion()),
        );

        return \count($open);
    }

    /**
     * Der belegte Platz — aus den Systemtabellen und nicht über eine Zählung.
     */
    private function size(): string
    {
        try {
            return (string) $this->database->fetchOne('SELECT pg_size_pretty(pg_database_size(current_database()))');
        } catch (DbalException) {
            return '—';
        }
    }
}
