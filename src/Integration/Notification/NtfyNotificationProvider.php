<?php

declare(strict_types=1);

namespace App\Integration\Notification;

use App\Enum\NotificationChannelKind;
use App\Port\Dto\Notification;
use App\Port\NotificationProviderInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Versand über ntfy.
 *
 * Selbst betreibbar und ohne Konto. Der Server steht im eigenen Netz oder bei ntfy.sh;
 * das Thema ist die Adresse, und ein Schlüssel ist nur nötig, wenn der Server einen verlangt.
 *
 * Betreff und Text gehen getrennt. ntfy kennt eine Titelzeile; sie in den Rumpf zu
 * schreiben ergäbe eine Meldung, deren erste Zeile doppelt steht.
 */
final readonly class NtfyNotificationProvider implements NotificationProviderInterface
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
        return 'ntfy';
    }

    public function timeout(): int
    {
        return self::TIMEOUT;
    }

    public function supports(string $channel): bool
    {
        return NotificationChannelKind::Ntfy->value === $channel;
    }

    public function send(Notification $notification): void
    {
        $channel = NotificationChannelKind::Ntfy->value;
        $headers = ['Title' => $notification->subject];

        if (null !== $notification->secret) {
            $headers['Authorization'] = 'Bearer '.$notification->secret;
        }

        $this->post(
            $this->client,
            $this->baseOf($notification->endpoint, $channel).'/'.rawurlencode($notification->recipient),
            ['headers' => $headers, 'body' => $notification->body],
            $channel,
        );
    }
}
