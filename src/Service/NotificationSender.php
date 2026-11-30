<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\NotificationChannel;
use App\Port\Dto\ConnectionCheck;
use App\Port\Dto\Notification as Message;
use App\Port\Exception\IntegrationException;
use App\Port\Exception\UnexpectedResponseException;
use App\Port\NotificationProviderInterface;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Der eine Weg nach draußen: Weg wählen, Geheimnis entschlüsseln, senden.
 *
 * Kein Aufrufer baut die Nachricht des Ports selbst. Sonst gäbe es eine zweite Stelle,
 * an der ein Geheimnis entschlüsselt wird — und eine zweite, an der es versehentlich in
 * einem Protokoll landet.
 *
 * Der Fehlschlag wird berichtet, nicht geworfen. In der Oberfläche soll stehen, was
 * nicht ging; ob ein zweiter Versuch lohnt, steht als eigene Angabe daneben.
 */
#[WithMonologChannel('notification')]
final readonly class NotificationSender
{
    /**
     * @param iterable<NotificationProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator('app.notification_provider')]
        private iterable $providers,
        private NotificationChannelSecrets $secrets,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Schickt eine Nachricht über diesen Weg.
     */
    public function send(NotificationChannel $channel, string $subject, string $body): ConnectionCheck
    {
        $moment = $this->clock->now();

        try {
            $this->providerFor($channel)->send($this->messageFor($channel, $subject, $body));
        } catch (IntegrationException $failure) {
            return $this->refused($channel, $failure, $moment);
        }

        $channel->succeeded($moment);

        return new ConnectionCheck(true, 'notification.channel.delivered', $moment);
    }

    /**
     * Der Anbieter für diesen Weg.
     *
     * @throws UnexpectedResponseException wenn keiner ihn beherrscht — das ist ein Weg, den
     *                                     jemand eingerichtet hat und den es nicht mehr gibt
     */
    private function providerFor(NotificationChannel $channel): NotificationProviderInterface
    {
        foreach ($this->providers as $provider) {
            if ($provider->supports($channel->getKind()->value)) {
                return $provider;
            }
        }

        throw new UnexpectedResponseException('Für diesen Weg gibt es keine Anbindung.', ['channel' => $channel->getKind()->value]);
    }

    private function messageFor(NotificationChannel $channel, string $subject, string $body): Message
    {
        return new Message(
            $channel->getKind()->value,
            $channel->getRecipient(),
            $subject,
            $body,
            $channel->getEndpoint(),
            $this->secrets->reveal($channel),
        );
    }

    /**
     * Hält den Fehlschlag fest — mit Grund, ohne Zugangsdaten.
     */
    private function refused(
        NotificationChannel $channel,
        IntegrationException $failure,
        \DateTimeImmutable $moment,
    ): ConnectionCheck {
        $channel->failed($moment, $failure->getMessage());

        $this->logger->warning('Der Versandweg {channel} hat nicht getragen: {reason}', [
            'channel' => $channel->getName(),
            'kind' => $channel->getKind()->value,
            'reason' => $failure->getMessage(),
            'retryable' => $failure->isRetryable(),
        ]);

        return new ConnectionCheck(
            false,
            $failure->getMessage(),
            $moment,
            retryable: $failure->isRetryable(),
        );
    }
}
