<?php

declare(strict_types=1);

namespace App\Integration\Notification;

use App\Enum\NotificationChannelKind;
use App\Port\Dto\Notification;
use App\Port\NotificationProviderInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Versand an eine beliebige Adresse als JSON.
 *
 * Der allgemeinste der vier Wege. Was die Gegenstelle damit tut, geht die Anwendung
 * nichts an — sie schickt Betreff, Text und Zeitpunkt und wertet die Statuszeile aus.
 *
 * Das Geheimnis geht als Träger-Schlüssel in die Kopfzeile, nicht in den Rumpf. Ein
 * Schlüssel im Rumpf landet in jedem Protokoll der Gegenstelle.
 */
final readonly class WebhookNotificationProvider implements NotificationProviderInterface
{
    use SendsOverHttp;

    /** Fünfzehn Sekunden. Eine Gegenstelle, die länger braucht, blockiert den Lauf. */
    private const int TIMEOUT = 15;

    public function __construct(
        private HttpClientInterface $client,
    ) {
    }

    public function name(): string
    {
        return 'Webhook';
    }

    public function timeout(): int
    {
        return self::TIMEOUT;
    }

    public function supports(string $channel): bool
    {
        return NotificationChannelKind::Webhook->value === $channel;
    }

    public function send(Notification $notification): void
    {
        $options = [
            'json' => [
                'subject' => $notification->subject,
                'body' => $notification->body,
                'recipient' => $notification->recipient,
            ],
        ];

        if (null !== $notification->secret) {
            $options['headers'] = ['Authorization' => 'Bearer '.$notification->secret];
        }

        $this->post(
            $this->client,
            $this->baseOf($notification->endpoint, NotificationChannelKind::Webhook->value),
            $options,
            NotificationChannelKind::Webhook->value,
        );
    }
}
