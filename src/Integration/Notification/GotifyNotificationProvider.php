<?php

declare(strict_types=1);

namespace App\Integration\Notification;

use App\Enum\NotificationChannelKind;
use App\Port\Dto\Notification;
use App\Port\NotificationProviderInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Versand über Gotify.
 *
 * Der Anwendungsschlüssel ist Pflicht. Gotify ordnet Nachrichten über ihn einer
 * Anwendung zu; ohne ihn gibt es keinen Empfänger, und ein Versand ohne Schlüssel wäre ein
 * Aufruf, der nie ankommt.
 *
 * Der Schlüssel geht in die Kopfzeile, nicht in die Adresse. In der Adresse stünde er in
 * jedem Zugriffsprotokoll des Servers.
 */
final readonly class GotifyNotificationProvider implements NotificationProviderInterface
{
    use SendsOverHttp;

    /** Fünfzehn Sekunden, wie beim Webhook: Eine Gegenstelle, die länger braucht, blockiert den Lauf. */
    private const int TIMEOUT = 15;

    public function __construct(
        private HttpClientInterface $client,
    ) {
    }

    public function name(): string
    {
        return 'Gotify';
    }

    public function timeout(): int
    {
        return self::TIMEOUT;
    }

    public function supports(string $channel): bool
    {
        return NotificationChannelKind::Gotify->value === $channel;
    }

    public function send(Notification $notification): void
    {
        $channel = NotificationChannelKind::Gotify->value;

        $this->post(
            $this->client,
            $this->baseOf($notification->endpoint, $channel).'/message',
            [
                'headers' => ['X-Gotify-Key' => (string) $notification->secret],
                'json' => ['title' => $notification->subject, 'message' => $notification->body],
            ],
            $channel,
        );
    }
}
