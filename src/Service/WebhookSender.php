<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Webhook;
use App\Entity\WebhookDelivery;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookRepository;
use App\ValueObject\DispatchResult;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Schickt hinaus, was in der Schlange steht.
 *
 * Ein nicht erreichbares Ziel hält die übrigen nicht auf. Jede Zustellung steht für
 * sich; scheitert eine, geht die nächste trotzdem hinaus.
 *
 * Wiederholt wird mit wachsender Verzögerung. Ein gestörter Server wird nicht zusätzlich
 * bedrängt — und nach der letzten Wiederholung bleibt die Zustellung sichtbar im Fehlerkorb
 * stehen, statt zu verschwinden.
 *
 * Ein dauerhaft nicht erreichbares Ziel wird abgeschaltet und das gemeldet. Ein Ziel, das
 * seit Wochen ins Leere läuft, erzeugt sonst bei jedem Ereignis Last und Protokollzeilen,
 * ohne dass jemand etwas davon hat.
 *
 * Jeder ausgehende Aufruf hat ein Zeitlimit. Ohne Grenze bindet ein hängender Aufruf
 * einen Arbeiter, und der nächste Lauf staut sich dahinter auf.
 */
final readonly class WebhookSender
{
    /** So oft wird eine gescheiterte Zustellung erneut versucht. */
    public const string ATTEMPTS = 'webhook.attempts';

    /** Minuten bis zur ersten Wiederholung; jede weitere wartet doppelt so lange. */
    public const string RETRY_MINUTES = 'webhook.retry_minutes';

    /** Fehlschläge in Folge, nach denen das Ziel abgeschaltet wird. */
    public const string FAILURE_LIMIT = 'webhook.failure_limit';

    /** So viele Zustellungen gehen je Lauf hinaus. Gewählter Richtwert, nicht gemessen. */
    private const int BATCH = 50;

    /** So lange hält ein Lauf die Schlange, bevor die Sperre von selbst verfällt. */
    private const int LOCK_SECONDS = 300;

    public function __construct(
        private LockFactory $locks,
        private HttpClientInterface $client,
        private WebhookDeliveryRepository $deliveries,
        private WebhookRepository $webhooks,
        private WebhookSecrets $secrets,
        private WebhookSignature $signature,
        private SettingService $settings,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire('%app.connection.timeout%')]
        private int $timeout,
    ) {
    }

    public function dispatch(): DispatchResult
    {
        // Zwei Läufe gleichzeitig läsen dieselben fälligen Zustellungen und schickten sie
        // doppelt hinaus. Wer die Sperre nicht bekommt, überlässt die Schlange dem anderen.
        $lock = $this->locks->createLock('webhook-dispatch', self::LOCK_SECONDS);

        if (!$lock->acquire()) {
            return new DispatchResult(0, 0);
        }

        try {
            $moment = $this->clock->now();
            $delivered = 0;
            $failed = 0;

            foreach ($this->deliveries->findDue($moment, self::BATCH) as $delivery) {
                // Viele tote Ziele dauern länger als die Sperre. Verfiele sie im Lauf, schickte ein
                // zweiter Lauf dieselben Einträge noch einmal.
                $lock->refresh();
                $this->deliver($delivery, $moment) ? ++$delivered : ++$failed;
            }

            return new DispatchResult($delivered, $failed);
        } finally {
            $lock->release();
        }
    }

    /**
     * Schickt eine Zustellung und schreibt ihren Ausgang fest.
     */
    public function deliver(WebhookDelivery $delivery, \DateTimeImmutable $moment): bool
    {
        $webhook = $delivery->getWebhook();
        $body = json_encode($this->envelope($delivery, $moment), \JSON_THROW_ON_ERROR);
        $problem = $this->send($webhook, $delivery, $body, $moment);

        if (null === $problem) {
            $delivery->succeeded($moment);
            $webhook->succeeded($moment);
            $this->deliveries->save($delivery);
            $this->webhooks->save($webhook);

            return true;
        }

        $delivery->failed($moment, $problem, $this->nextAttemptAt($delivery, $moment));
        $webhook->failed($moment, $problem);
        $this->deliveries->save($delivery);
        $this->disableIfHopeless($webhook);
        $this->webhooks->save($webhook);

        return false;
    }

    /**
     * Der Umschlag, in dem ein Ereignis hinausgeht.
     *
     * Der Zeitpunkt gehört hinein und in die Signatur. Sonst ließe sich ein
     * mitgeschnittener Aufruf beliebig oft wiederholen, ohne dass der Empfänger es sähe.
     *
     * @return array<string, mixed>
     */
    private function envelope(WebhookDelivery $delivery, \DateTimeImmutable $moment): array
    {
        return [
            'event' => $delivery->getEvent()->value,
            'id' => $delivery->getId(),
            'sentAt' => $moment->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM),
            'data' => $delivery->getPayload(),
        ];
    }

    /**
     * Schickt den Aufruf. Gibt den Grund zurück, wenn er nicht ankam — sonst nichts.
     */
    private function send(Webhook $webhook, WebhookDelivery $delivery, string $body, \DateTimeImmutable $moment): ?string
    {
        $headers = [
            'Content-Type' => 'application/json',
            WebhookSignature::EVENT_HEADER => $delivery->getEvent()->value,
        ];

        $secret = $this->secrets->reveal($webhook);

        if (null !== $secret) {
            $headers[WebhookSignature::HEADER] = $this->signature->sign($secret, $body, $moment);
        }

        try {
            $status = $this->client->request('POST', $webhook->getTarget(), [
                'headers' => $headers,
                'body' => $body,
                'timeout' => $this->timeout,
                // Das Ziel ist die eingetragene Adresse und keine, auf die sie weiterleitet.
                // Eine Weiterleitung schickte Signatur und Inhalt an einen Ort, den niemand
                // eingetragen hat — sie gilt als gescheiterte Zustellung.
                'max_redirects' => 0,
            ])->getStatusCode();
        } catch (TransportExceptionInterface $failure) {
            // Ohne die Adresse: Sie kann einen Schlüssel im Pfad tragen.
            $this->logger->warning('Zustellung an "{webhook}" fehlgeschlagen: {reason}', [
                'webhook' => $webhook->getName(),
                'reason' => $failure->getMessage(),
            ]);

            return 'transport';
        }

        return $status >= 200 && $status < 300 ? null : 'status '.$status;
    }

    /**
     * Wann der nächste Versuch frühestens läuft — oder nichts, wenn es keinen mehr gibt.
     */
    private function nextAttemptAt(WebhookDelivery $delivery, \DateTimeImmutable $moment): ?\DateTimeImmutable
    {
        // Der laufende Versuch ist noch nicht gezählt; er zählt gleich mit.
        $used = $delivery->getAttempts() + 1;

        if ($used >= $this->settings->getInt(self::ATTEMPTS)) {
            return null;
        }

        $minutes = $this->settings->getInt(self::RETRY_MINUTES) * 2 ** ($used - 1);

        return $moment->modify(\sprintf('+%d minutes', $minutes));
    }

    /**
     * Schaltet ein Ziel ab, das dauerhaft nicht erreichbar ist.
     */
    private function disableIfHopeless(Webhook $webhook): void
    {
        if (!$webhook->isActive() || $webhook->getConsecutiveFailures() < $this->settings->getInt(self::FAILURE_LIMIT)) {
            return;
        }

        $webhook->disable();

        // Ohne diese Meldung verschwände das Ziel stillschweigend, und niemand wüsste,
        // warum keine Ereignisse mehr ankommen.
        $this->logger->error('Ziel "{webhook}" abgeschaltet: {failures} Zustellungen in Folge gescheitert.', [
            'webhook' => $webhook->getName(),
            'failures' => $webhook->getConsecutiveFailures(),
        ]);
    }
}
