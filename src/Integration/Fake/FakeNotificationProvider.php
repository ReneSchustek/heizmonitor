<?php

declare(strict_types=1);

namespace App\Integration\Fake;

use App\Port\Dto\Notification;
use App\Port\Exception\AuthenticationFailedException;
use App\Port\Exception\NotReachableException;
use App\Port\NotificationProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Ein Benachrichtigungsweg, der nichts verschickt, sondern behält.
 *
 * Damit lässt sich prüfen, ob und was benachrichtigt worden wäre, ohne dass eine
 * Nachricht das Haus verlässt. Registriert ausschließlich in `dev` und `test`.
 *
 * Sie übernimmt keinen Weg, solange man es ihr nicht sagt. Eine Attrappe, die von sich
 * aus jeden Weg an sich zieht, machte in der Entwicklungsumgebung jeden echten Testversand
 * unmöglich — und niemand merkte, dass er gar nicht hinausging.
 *
 * Sie kann auf Ansage scheitern, wiederholbar oder nicht. Sonst ließe sich die Regel
 * nicht prüfen, ob ein zweiter Versuch überhaupt Aussicht hat.
 *
 * Der Vorrang stellt sie in der Reihe vor die echten Wege: Übernimmt sie einen, gewinnt sie.
 */
#[AutoconfigureTag('app.notification_provider', ['priority' => 100])]
final class FakeNotificationProvider implements NotificationProviderInterface
{
    /** @var list<Notification> */
    private array $sent = [];

    /** @var list<string> */
    private array $handled = [];

    private bool $failing = false;

    private bool $retryable = true;

    public function name(): string
    {
        return 'Attrappe Benachrichtigung';
    }

    public function timeout(): int
    {
        // Sekunden; die Attrappe wartet auf nichts, der Wert erfüllt nur die Schnittstelle.
        return 5;
    }

    public function supports(string $channel): bool
    {
        return \in_array($channel, $this->handled, true);
    }

    public function send(Notification $notification): void
    {
        if ($this->failing) {
            throw $this->retryable ? new NotReachableException('notification.channel.unreachable', ['channel' => $notification->channel]) : new AuthenticationFailedException('notification.channel.refused', ['channel' => $notification->channel]);
        }

        $this->sent[] = $notification;
    }

    /**
     * Lässt die Attrappe diesen Weg übernehmen.
     */
    public function handle(string ...$channels): void
    {
        foreach ($channels as $channel) {
            $this->handled[] = $channel;
        }
    }

    /**
     * @return list<Notification>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    /**
     * Lässt jeden weiteren Versand scheitern.
     *
     * @param bool $retryable ob ein zweiter Versuch Aussicht hätte
     */
    public function failWith(bool $retryable = true): void
    {
        $this->failing = true;
        $this->retryable = $retryable;
    }

    public function succeed(): void
    {
        $this->failing = false;
    }

    public function reset(): void
    {
        $this->sent = [];
        $this->handled = [];
        $this->failing = false;
        $this->retryable = true;
    }
}
