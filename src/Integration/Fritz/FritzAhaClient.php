<?php

declare(strict_types=1);

namespace App\Integration\Fritz;

use App\Port\Dto\Credentials;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\TimeoutException;
use App\Port\Exception\UnexpectedResponseException;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Die Aufrufe der Hausautomations-Schnittstelle der Box.
 *
 * Eine abgelaufene Sitzung ist kein Fehler, sondern ein Zustand. Die Box antwortet dann
 * mit 403. Der Aufruf verwirft die Kennung, meldet sich neu an und versucht es genau
 * einmal erneut — sonst müsste jeder Aufrufer diese Eigenheit kennen.
 */
final readonly class FritzAhaClient
{
    private const string ENDPOINT = '/webservices/homeautoswitch.lua';

    /** Mit diesem Statuscode antwortet die Box, wenn die Sitzung nicht mehr gilt. */
    private const int SESSION_EXPIRED = 403;

    public function __construct(
        private HttpClientInterface $client,
        private FritzSessionManager $sessions,
    ) {
    }

    /**
     * Der Stand aller Geräte in einer Antwort.
     */
    public function deviceList(Credentials $credentials, int $timeout): \SimpleXMLElement
    {
        return FritzXml::parse($this->command($credentials, $timeout, 'getdevicelistinfos'), $credentials->address);
    }

    /**
     * Ein Aufruf mit Rückgabe als Text — für Befehle, deren Antwort keine Struktur hat.
     *
     * @param array<string, string|int> $parameters
     */
    public function command(Credentials $credentials, int $timeout, string $command, array $parameters = []): string
    {
        $sid = $this->sessions->sessionId($credentials, $timeout);
        $status = 0;
        $content = $this->call($credentials, $timeout, $sid, $command, $parameters, $status);

        if (self::SESSION_EXPIRED !== $status) {
            return $content;
        }

        // Ein zweiter Versuch, und nur wegen der abgelaufenen Sitzung. Eine Schleife an dieser
        // Stelle liefe endlos, wenn die Box den Aufruf auch mit frischer Sitzung abweist.
        $this->sessions->forget($credentials->address);
        $sid = $this->sessions->sessionId($credentials, $timeout);

        $content = $this->call($credentials, $timeout, $sid, $command, $parameters, $status);

        if (self::SESSION_EXPIRED === $status) {
            throw new UnexpectedResponseException('Die Box weist die Sitzung auch nach erneuter Anmeldung ab.', ['address' => $credentials->address, 'command' => $command]);
        }

        return $content;
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function call(
        Credentials $credentials,
        int $timeout,
        string $sid,
        string $command,
        array $parameters,
        int &$status,
    ): string {
        $url = rtrim($credentials->address, '/').self::ENDPOINT;

        try {
            $response = $this->client->request('GET', $url, [
                'timeout' => $timeout,
                'query' => ['sid' => $sid, 'switchcmd' => $command, ...$parameters],
            ]);

            $status = $response->getStatusCode();

            if (self::SESSION_EXPIRED === $status) {
                return '';
            }

            // `getContent(false)` wirft nicht von sich aus: Was die Box mit einem
            // Fehlerstatus schickt, wird hier eingeordnet und nicht als Transportfehler
            // ausgegeben — die beiden verlangen verschiedene Reaktionen.
            if ($status >= 400) {
                throw new UnexpectedResponseException('Die Box hat den Aufruf abgewiesen.', ['address' => $credentials->address, 'command' => $command, 'status' => $status]);
            }

            return $response->getContent(false);
        } catch (TimeoutExceptionInterface $exception) {
            throw new TimeoutException('Die Box hat nicht rechtzeitig geantwortet.', ['address' => $credentials->address, 'command' => $command, 'timeout' => $timeout, 'reason' => self::withoutQuery($exception->getMessage())]);
        } catch (TransportExceptionInterface $exception) {
            throw new NotReachableException('Die Box ist nicht erreichbar.', ['address' => $credentials->address, 'command' => $command, 'reason' => self::withoutQuery($exception->getMessage())]);
        }
    }

    /**
     * Die Meldung des HTTP-Clients ohne Abfrageteil.
     *
     * Er nennt die aufgerufene Adresse, und in ihr steht die Sitzungskennung. Die rohe
     * Ausnahme wird deshalb nicht weitergereicht — sie landete mit der Kennung im Protokoll.
     */
    private static function withoutQuery(string $message): string
    {
        return (string) preg_replace('/\?[^\s"\']*/', '', $message);
    }
}
