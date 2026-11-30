<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\Service\SettingService;
use App\ValueObject\OperationReading;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;

/**
 * Wie viel in den Warteschlangen liegt — und was im Fehlerkorb steht.
 *
 * Eine wachsende Schlange ist der Beweis, dass der Verbraucher steht. Die Anwendung
 * nimmt weiter Aufträge an; nur bearbeitet sie niemand mehr. Von außen sieht man das erst,
 * wenn die Folgen auffallen.
 *
 * Der Fehlerkorb ist eine eigene Zahl. Was dort liegt, wird nie von selbst wieder
 * versucht; es wartet auf einen Menschen.
 */
final readonly class QueueCheck implements OperationCheck
{
    /** Wie viele offene Nachrichten die Schlange tragen darf, bevor sie als auffällig gilt. */
    public const string PENDING = 'operations.queue_pending';

    /** Die Tabelle des Doctrine-Transports. */
    private const string TABLE = 'messenger_messages';

    public function __construct(
        private Connection $database,
        private SettingService $settings,
    ) {
    }

    public function key(): string
    {
        return 'queue';
    }

    public function position(): int
    {
        return 50;
    }

    public function inspect(): OperationReading
    {
        if (!$this->exists()) {
            // Ohne Tabelle gibt es keinen Transport in der Datenbank — etwa im Betrieb mit
            // einem anderen Transport. Das ist kein Fehler, nur keine Auskunft.
            return new OperationReading($this->key(), FindingSeverity::Info, '—', [], 'operations.queue.no_transport');
        }

        $pending = $this->countIn('async');
        $failed = $this->countIn('failed');

        $details = [
            'operations.queue.failed' => (string) $failed,
            'operations.queue.oldest' => $this->oldest(),
        ];
        $note = $failed > 0 ? 'operations.queue.has_failed' : null;
        $limit = $this->settings->getInt(self::PENDING);

        if (null === $note && $pending > $limit) {
            $note = 'operations.queue.backlog';
            $details['operations.limit'] = (string) $limit;
        }

        return new OperationReading(
            $this->key(),
            $this->severityOf($pending, $failed),
            (string) $pending,
            $details,
            $note,
        );
    }

    private function severityOf(int $pending, int $failed): FindingSeverity
    {
        if ($failed > 0) {
            return FindingSeverity::Remarkable;
        }

        return $pending > $this->settings->getInt(self::PENDING)
            ? FindingSeverity::Remarkable
            : FindingSeverity::Normal;
    }

    private function countIn(string $queue): int
    {
        return (int) $this->database->fetchOne(
            'SELECT COUNT(*) FROM '.self::TABLE.' WHERE queue_name = :queue AND delivered_at IS NULL',
            ['queue' => $queue],
        );
    }

    /**
     * Wie alt die älteste unbearbeitete Nachricht ist — die Zahl, an der ein Stillstand
     * zuerst sichtbar wird.
     */
    private function oldest(): string
    {
        $found = $this->database->fetchOne(
            'SELECT min(created_at) FROM '.self::TABLE.' WHERE delivered_at IS NULL',
        );

        // Die Warteschlange legt ihre Zeiten in UTC ab; ohne Angabe läse PHP sie in der
        // Zeitzone des Servers.
        return \is_string($found) ? (new \DateTimeImmutable($found, new \DateTimeZone('UTC')))->format('d.m.Y H:i') : '—';
    }

    private function exists(): bool
    {
        try {
            return $this->database->createSchemaManager()->tablesExist([self::TABLE]);
        } catch (DbalException) {
            return false;
        }
    }
}
