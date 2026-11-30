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
 * Die Konfiguration einzelner Geräte über die REST-Schnittstelle der Box (ab FRITZ!OS 8.20).
 *
 * AHA kann keinen Urlaub setzen, REST kann es. Die Anmeldung ist dieselbe; die
 * Sitzungskennung geht hier als Kopfzeile mit statt als Teil der Adresse.
 *
 * Eine verweigerte Antwort heißt zweierlei: abgelaufene Sitzung oder fehlendes Recht. Nach
 * genau einer neuen Anmeldung bleibt nur das fehlende Recht — und das sagt die Meldung dann
 * auch. FRITZ!OS 8.25 meldet es als 400 mit dem Fehlercode 3001, nicht als 403.
 */
final readonly class FritzRestClient
{
    private const string UNITS = '/api/v0/smarthome/configuration/units/';

    private const string PERMISSION_DENIED = '/"code"\s*:\s*3001\b/';

    private const int BAD_REQUEST = 400;
    private const int FORBIDDEN = 403;
    private const int UNAUTHORIZED = 401;
    private const int NOT_FOUND = 404;
    private const int FIRST_ERROR_STATUS = 400;

    public function __construct(
        private HttpClientInterface $client,
        private FritzSessionManager $sessions,
    ) {
    }

    /**
     * Die Konfiguration eines Geräts, so wie die Box sie führt.
     *
     * @return array<mixed>
     */
    public function unit(Credentials $credentials, int $timeout, string $uid): array
    {
        $content = $this->authorized($credentials, $timeout, 'GET', $uid, null);

        try {
            $decoded = json_decode($content, true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnexpectedResponseException('Die Box hat keine lesbare Konfiguration geliefert.', ['address' => $credentials->address, 'unit' => $uid]);
        }

        if (!\is_array($decoded)) {
            throw new UnexpectedResponseException('Die Box hat keine lesbare Konfiguration geliefert.', ['address' => $credentials->address, 'unit' => $uid]);
        }

        return $decoded;
    }

    /**
     * Schreibt einen Teil der Konfiguration. Was nicht im Körper steht, lässt die Box stehen.
     *
     * @param array<string, mixed> $body
     */
    public function updateUnit(Credentials $credentials, int $timeout, string $uid, array $body): void
    {
        $this->authorized($credentials, $timeout, 'PUT', $uid, $body);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function authorized(Credentials $credentials, int $timeout, string $method, string $uid, ?array $body): string
    {
        $status = 0;
        $content = $this->call($credentials, $timeout, $this->sessions->sessionId($credentials, $timeout), $method, $uid, $body, $status);

        if (!$this->refusesAccess($status, $content)) {
            return $content;
        }

        // Genau ein zweiter Versuch, und nur wegen der Sitzung. Ein fehlendes Recht wird
        // durch eine Schleife nicht erteilt.
        $this->sessions->forget($credentials->address);
        $content = $this->call($credentials, $timeout, $this->sessions->sessionId($credentials, $timeout), $method, $uid, $body, $status);

        if ($this->refusesAccess($status, $content)) {
            throw new UnexpectedResponseException('Die Box verweigert die Gerätekonfiguration. Der Benutzer braucht in der FRITZ!Box das Recht „FRITZ!Box Einstellungen".', ['address' => $credentials->address, 'unit' => $uid, 'status' => $status]);
        }

        return $content;
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function call(
        Credentials $credentials,
        int $timeout,
        string $sid,
        string $method,
        string $uid,
        ?array $body,
        int &$status,
    ): string {
        // Die Kennung eines Geräts enthält ein Leerzeichen; in der Adresse wird es kodiert.
        $url = rtrim($credentials->address, '/').self::UNITS.rawurlencode($uid);
        $options = [
            'timeout' => $timeout,
            'headers' => ['Authorization' => 'AVM-SID '.$sid, 'Accept' => 'application/json'],
        ];

        if (null !== $body) {
            $options['json'] = $body;
        }

        try {
            $response = $this->client->request($method, $url, $options);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (TimeoutExceptionInterface $exception) {
            throw new TimeoutException('Die Box hat nicht rechtzeitig geantwortet.', ['address' => $credentials->address, 'unit' => $uid, 'timeout' => $timeout], $exception);
        } catch (TransportExceptionInterface $exception) {
            throw new NotReachableException('Die Box ist nicht erreichbar.', ['address' => $credentials->address, 'unit' => $uid], $exception);
        }

        if (self::NOT_FOUND === $status) {
            throw new UnexpectedResponseException('Die Box kennt das Gerät oder die Schnittstelle nicht. Urlaubszeiträume brauchen FRITZ!OS 8.20 oder neuer.', ['address' => $credentials->address, 'unit' => $uid]);
        }

        if ($status >= self::FIRST_ERROR_STATUS && !$this->refusesAccess($status, $content)) {
            throw new UnexpectedResponseException('Die Box hat die Gerätekonfiguration abgewiesen.', ['address' => $credentials->address, 'unit' => $uid, 'status' => $status, 'answer' => mb_substr($content, 0, 500)]);
        }

        return $content;
    }

    private function refusesAccess(int $status, string $content): bool
    {
        if (self::FORBIDDEN === $status || self::UNAUTHORIZED === $status) {
            return true;
        }

        return self::BAD_REQUEST === $status && 1 === preg_match(self::PERMISSION_DENIED, $content);
    }
}
