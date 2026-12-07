<?php

declare(strict_types=1);

namespace App\Integration\Fritz;

use App\Port\Dto\Credentials;
use App\Port\Exception\AuthenticationFailedException;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\TimeoutException;
use App\Port\Exception\UnexpectedResponseException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Die Anmeldung an der Box und die Verwaltung der Sitzungskennung.
 *
 * Die Kennung ist ein Geheimnis wie das Kennwort. Sie steht in keinem Protokoll, in
 * keiner Fehlermeldung und in keiner Datenbank — sie lebt im Arbeitsspeicher dieses
 * Prozesses und stirbt mit ihm. Wer sie hat, ist angemeldet; sie ist damit ein
 * Zugangsdatum auf Zeit.
 *
 * Das Anmeldeverfahren ergibt sich aus der Antwort der Box, nicht aus einer
 * Einstellung. Neuere Fassungen fordern mit einem PBKDF2-Muster auf, ältere mit einem
 * MD5-Muster. Eine Einstellung dafür wäre eine Frage an den Benutzer, die er nicht
 * beantworten kann und die die Box selbst beantwortet.
 */
final class FritzSessionManager
{
    /** Ab diesem Statuscode hat die Box den Aufruf nicht bearbeitet. */
    private const int FIRST_ERROR_STATUS = 400;

    /** Die Box meldet diese Kennung, wenn niemand angemeldet ist. */
    private const string NO_SESSION = '0000000000000000';

    /**
     * So lange gilt eine Kennung hier als brauchbar. Die Box wirft sie nach etwa zwanzig
     * Minuten Untätigkeit weg; mit zehn bleibt Luft, ohne bei jedem Aufruf neu anzumelden.
     */
    private const int LIFETIME_SECONDS = 600;

    /** @var array<string, array{sid: string, until: \DateTimeImmutable}> je Adresse und Benutzer */
    private array $sessions = [];

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Eine gültige Sitzungskennung — aus dem Speicher oder frisch erworben.
     */
    public function sessionId(Credentials $credentials, int $timeout): string
    {
        $known = $this->sessions[self::keyOf($credentials)] ?? null;

        if (null !== $known && $known['until'] > $this->clock->now()) {
            return $known['sid'];
        }

        return $this->logIn($credentials, $timeout);
    }

    /**
     * Verwirft die gespeicherte Kennung. Wird gerufen, wenn die Box einen Aufruf mit
     * „nicht angemeldet" beantwortet — dann war sie abgelaufen, und der nächste Versuch
     * meldet sich neu an.
     */
    public function forget(Credentials $credentials): void
    {
        unset($this->sessions[self::keyOf($credentials)]);
    }

    private function logIn(Credentials $credentials, int $timeout): string
    {
        $challenge = $this->requestChallenge($credentials, $timeout);
        $response = FritzChallenge::answer($challenge, $credentials->password);

        $document = $this->call(
            $credentials,
            $timeout,
            ['username' => $credentials->username, 'response' => $response],
        );

        $sid = self::textOf($document, 'SID');

        if (self::NO_SESSION === $sid) {
            // Kein erneuter Versuch: Ein falsches Kennwort wird beim zweiten Mal nicht
            // richtig, und die Box sperrt nach einigen Fehlversuchen für Minuten.
            throw new AuthenticationFailedException('Die Box hat die Anmeldung abgelehnt.', ['address' => $credentials->address, 'username' => $credentials->username]);
        }

        $this->sessions[self::keyOf($credentials)] = [
            'sid' => $sid,
            'until' => $this->clock->now()->modify(\sprintf('+%d seconds', self::LIFETIME_SECONDS)),
        ];

        return $sid;
    }

    private function requestChallenge(Credentials $credentials, int $timeout): string
    {
        $challenge = self::textOf($this->call($credentials, $timeout, []), 'Challenge');

        if ('' === $challenge) {
            throw new UnexpectedResponseException('Die Box hat keine Aufforderung geschickt.', ['address' => $credentials->address]);
        }

        return $challenge;
    }

    /**
     * @param array<string, string> $body
     */
    private function call(Credentials $credentials, int $timeout, array $body): \SimpleXMLElement
    {
        $url = rtrim($credentials->address, '/').'/login_sid.lua?version=2';

        try {
            $response = $this->client->request([] === $body ? 'GET' : 'POST', $url, [
                'timeout' => $timeout,
                'body' => $body,
            ]);

            $status = $response->getStatusCode();
            // `getContent(false)` wirft bei einem Fehlerstatus nicht: Ob die Box gar nicht
            // erreichbar war oder nur unerwartet geantwortet hat, sind zwei verschiedene
            // Auskünfte an den Benutzer.
            $content = $response->getContent(false);
        } catch (TimeoutExceptionInterface $exception) {
            throw new TimeoutException('Die Box hat nicht rechtzeitig geantwortet.', ['address' => $credentials->address, 'timeout' => $timeout], $exception);
        } catch (TransportExceptionInterface $exception) {
            throw new NotReachableException('Die Box ist nicht erreichbar.', ['address' => $credentials->address], $exception);
        }

        if ($status >= self::FIRST_ERROR_STATUS) {
            throw new UnexpectedResponseException('Die Box hat die Anmeldung abgewiesen.', ['address' => $credentials->address, 'status' => $status]);
        }

        return FritzXml::parse($content, $credentials->address);
    }

    /**
     * Zwei Verbindungen an derselben Anlage mit verschiedenen Benutzern haben verschiedene
     * Rechte und teilen sich deshalb keine Sitzung.
     */
    private static function keyOf(Credentials $credentials): string
    {
        return $credentials->address."\n".$credentials->username;
    }

    private static function textOf(\SimpleXMLElement $document, string $element): string
    {
        return trim((string) ($document->{$element} ?? ''));
    }
}
