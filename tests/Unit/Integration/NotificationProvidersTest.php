<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration;

use App\Enum\NotificationChannelKind;
use App\Integration\Notification\GotifyNotificationProvider;
use App\Integration\Notification\NtfyNotificationProvider;
use App\Integration\Notification\WebhookNotificationProvider;
use App\Port\Dto\Notification;
use App\Port\Exception\AuthenticationFailedException;
use App\Port\Exception\IntegrationException;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\UnexpectedResponseException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Die drei Wege über HTTP.
 *
 * Der Schlüssel geht in eine Kopfzeile, nicht in die Adresse und nicht in den Rumpf. In
 * der Adresse stünde er in jedem Zugriffsprotokoll des Servers, im Rumpf in jedem
 * Anwendungsprotokoll.
 *
 * Die Unterscheidung der Fehler trägt den Wiederholungslauf. Ein abgelehnter Schlüssel
 * wird beim zweiten Versuch nicht angenommen; ihn zwanzigmal zu schicken sperrt nur das
 * Konto.
 */
#[CoversClass(NotificationChannelKind::class)]
#[CoversClass(WebhookNotificationProvider::class)]
#[CoversClass(NtfyNotificationProvider::class)]
#[CoversClass(GotifyNotificationProvider::class)]
final class NotificationProvidersTest extends TestCase
{
    public function testEachProviderServesExactlyItsOwnChannel(): void
    {
        $client = new MockHttpClient();

        self::assertTrue((new WebhookNotificationProvider($client))->supports('webhook'));
        self::assertFalse((new WebhookNotificationProvider($client))->supports('ntfy'));
        self::assertTrue((new NtfyNotificationProvider($client))->supports('ntfy'));
        self::assertTrue((new GotifyNotificationProvider($client))->supports('gotify'));
        self::assertFalse((new GotifyNotificationProvider($client))->supports('mail'));
    }

    public function testEachProviderNamesItselfAndItsTimeout(): void
    {
        $client = new MockHttpClient();

        self::assertSame('Webhook', (new WebhookNotificationProvider($client))->name());
        self::assertSame('ntfy', (new NtfyNotificationProvider($client))->name());
        self::assertSame('Gotify', (new GotifyNotificationProvider($client))->name());
        self::assertGreaterThan(0, (new GotifyNotificationProvider($client))->timeout());
    }

    public function testTheWebhookSendsSubjectAndBodyAsJson(): void
    {
        $seen = null;
        $client = $this->recording($seen, 200);

        (new WebhookNotificationProvider($client))->send($this->message('webhook', 'https://haus.example/hook'));

        self::assertNotNull($seen);
        self::assertSame('https://haus.example/hook', $seen['url']);
        self::assertStringContainsString('"subject":"Betreff"', (string) $seen['body']);
        self::assertContains('Authorization: Bearer sehr-geheim', $seen['headers']);
    }

    public function testTheWebhookWithoutASecretSendsNoAuthorisation(): void
    {
        $seen = null;
        $client = $this->recording($seen, 200);

        (new WebhookNotificationProvider($client))->send(
            new Notification('webhook', 'wer', 'Betreff', 'Text', 'https://haus.example/hook'),
        );

        self::assertNotNull($seen);
        self::assertNotContains('Authorization: Bearer sehr-geheim', $seen['headers']);
    }

    public function testNtfySendsTheSubjectAsTitleAndTheTopicInThePath(): void
    {
        $seen = null;
        $client = $this->recording($seen, 200);

        (new NtfyNotificationProvider($client))->send(
            new Notification('ntfy', 'heizung wohnung', 'Betreff', 'Text', 'https://ntfy.example/', 'sehr-geheim'),
        );

        self::assertNotNull($seen);
        // Das Thema steht in der Adresse und wird dafür verschlüsselt geschrieben; der
        // Schlüssel steht in der Kopfzeile und nirgends sonst.
        self::assertSame('https://ntfy.example/heizung%20wohnung', $seen['url']);
        self::assertContains('Title: Betreff', $seen['headers']);
        self::assertSame('Text', (string) $seen['body']);
        self::assertStringNotContainsString('sehr-geheim', $seen['url']);
    }

    public function testGotifyPutsTheKeyInAHeaderAndNotInTheAddress(): void
    {
        $seen = null;
        $client = $this->recording($seen, 200);

        (new GotifyNotificationProvider($client))->send($this->message('gotify', 'https://gotify.example'));

        self::assertNotNull($seen);
        self::assertSame('https://gotify.example/message', $seen['url']);
        self::assertContains('X-Gotify-Key: sehr-geheim', $seen['headers']);
        self::assertStringNotContainsString('sehr-geheim', $seen['url']);
    }

    public function testATrailingSlashDoesNotBecomeADoubleOne(): void
    {
        $seen = null;
        $client = $this->recording($seen, 200);

        (new GotifyNotificationProvider($client))->send($this->message('gotify', 'https://gotify.example/'));

        self::assertNotNull($seen);
        self::assertSame('https://gotify.example/message', $seen['url']);
    }

    public function testWithoutAnAddressNothingIsSent(): void
    {
        $client = new MockHttpClient();

        $this->expectException(UnexpectedResponseException::class);

        (new GotifyNotificationProvider($client))->send($this->message('gotify', null));
    }

    /**
     * @return iterable<string, array{int, class-string<IntegrationException>, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'ohne Berechtigung' => [401, AuthenticationFailedException::class, false];
        yield 'verweigert' => [403, AuthenticationFailedException::class, false];
        yield 'nicht gefunden' => [404, UnexpectedResponseException::class, false];
        // Eine Drosselung vergeht; aufgegeben wäre der Weg, obwohl er gleich wieder annähme.
        yield 'gedrosselt' => [429, NotReachableException::class, true];
        yield 'Serverstörung' => [500, NotReachableException::class, true];
        yield 'Dienst nicht verfügbar' => [503, NotReachableException::class, true];
    }

    /**
     * @param class-string<IntegrationException> $expected
     */
    #[DataProvider('statuses')]
    public function testARefusedSendBecomesTheMatchingFailure(int $status, string $expected, bool $retryable): void
    {
        $seen = null;
        $client = $this->recording($seen, $status);

        try {
            (new WebhookNotificationProvider($client))->send($this->message('webhook', 'https://haus.example/hook'));
            self::fail('Ein abgelehnter Versand muss gemeldet werden.');
        } catch (IntegrationException $failure) {
            self::assertInstanceOf($expected, $failure);
            self::assertSame($retryable, $failure->isRetryable());
            // Im Fehlerkontext steht kein Schlüssel: Er landet im Protokoll.
            self::assertStringNotContainsString('sehr-geheim', json_encode($failure->context(), \JSON_THROW_ON_ERROR));
        }
    }

    public function testATimeoutIsWorthASecondTry(): void
    {
        $client = new MockHttpClient(static function (): MockResponse {
            throw new TimeoutException('zu langsam');
        });

        try {
            (new NtfyNotificationProvider($client))->send($this->message('ntfy', 'https://ntfy.example'));
            self::fail('Eine Zeitüberschreitung muss gemeldet werden.');
        } catch (NotReachableException $failure) {
            self::assertTrue($failure->isRetryable());
        }
    }

    public function testAnUnreachableServerIsWorthASecondTry(): void
    {
        $client = new MockHttpClient(static function (): MockResponse {
            throw new TransportException('Name unbekannt');
        });

        $this->expectException(NotReachableException::class);

        (new NtfyNotificationProvider($client))->send($this->message('ntfy', 'https://ntfy.example'));
    }

    public function testEveryKindKnowsWhatItNeeds(): void
    {
        self::assertFalse(NotificationChannelKind::Mail->needsEndpoint());
        self::assertTrue(NotificationChannelKind::Ntfy->needsEndpoint());
        self::assertTrue(NotificationChannelKind::Gotify->needsSecret());
        self::assertFalse(NotificationChannelKind::Webhook->needsSecret());

        foreach (NotificationChannelKind::cases() as $kind) {
            self::assertSame('notification.channel.kinds.'.$kind->value, $kind->label());
            self::assertSame('notification.channel.help.'.$kind->value, $kind->help());
            self::assertSame('notification.channel.recipient.'.$kind->value, $kind->recipientLabel());
        }
    }

    private function message(string $channel, ?string $endpoint): Notification
    {
        return new Notification($channel, 'wer@example.org', 'Betreff', 'Text', $endpoint, 'sehr-geheim');
    }

    /**
     * Ein Klient, der festhält, was er verschickt hätte.
     *
     * @param array{url: string, headers: list<string>, body: ?string}|null $seen
     */
    private function recording(?array &$seen, int $status): HttpClientInterface
    {
        return new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen, $status): MockResponse {
            $body = $options['body'] ?? null;
            $seen = [
                'url' => $url,
                'headers' => array_values((array) ($options['headers'] ?? [])),
                'body' => \is_string($body) ? $body : null,
            ];

            return new MockResponse('', ['http_code' => $status]);
        });
    }
}
