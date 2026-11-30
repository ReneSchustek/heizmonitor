<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\Enum\NotificationState;
use App\Service\SettingService;
use App\ValueObject\OperationReading;
use Doctrine\DBAL\Connection;

/**
 * Was an Nachrichten liegen geblieben ist.
 *
 * Eine Benachrichtigung, die nicht ankommt, ist schlimmer als keine. Wer sie eingerichtet
 * hat, verlässt sich darauf und sieht nicht nach — und genau darum muss die Anwendung
 * selbst sagen, wenn sie nicht hinausgeht.
 */
final readonly class NotificationCheck implements OperationCheck
{
    /** Wie viele nicht zugestellte Nachrichten hingenommen werden, bevor es auffällig wird. */
    public const string PENDING = 'operations.notification_pending';

    public function __construct(
        private Connection $database,
        private SettingService $settings,
    ) {
    }

    public function key(): string
    {
        return 'notification';
    }

    public function position(): int
    {
        return 70;
    }

    public function inspect(): OperationReading
    {
        $failed = $this->countInState(NotificationState::Failed);
        $pending = $this->countInState(NotificationState::Pending);

        $details = [
            'operations.notification.failed' => (string) $failed,
            'operations.notification.pending' => (string) $pending,
        ];
        $note = $failed > 0 ? 'operations.notification.undelivered' : null;
        $limit = $this->settings->getInt(self::PENDING);

        if (null === $note && $pending > $limit) {
            $note = 'operations.notification.backlog';
            $details['operations.limit'] = (string) $limit;
        }

        return new OperationReading(
            $this->key(),
            $this->severityOf($failed, $pending),
            (string) ($failed + $pending),
            $details,
            $note,
        );
    }

    private function severityOf(int $failed, int $pending): FindingSeverity
    {
        if ($failed > 0) {
            return FindingSeverity::Remarkable;
        }

        return $pending > $this->settings->getInt(self::PENDING)
            ? FindingSeverity::Remarkable
            : FindingSeverity::Normal;
    }

    private function countInState(NotificationState $state): int
    {
        return (int) $this->database->fetchOne(
            'SELECT COUNT(*) FROM app_notification WHERE state = :state',
            ['state' => $state->value],
        );
    }
}
