<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Fritz;

use App\Integration\Fritz\FritzAhaClient;
use App\Integration\Fritz\FritzSessionManager;
use App\Port\Dto\Credentials;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\TimeoutException;
use App\Port\Exception\UnexpectedResponseException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Exception\TimeoutException as TransportTimeout;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Die Aufrufe der Hausautomations-Schnittstelle.
 *
 * Der interessante Fall ist die abgelaufene Sitzung: Sie ist kein Fehler, sondern ein
 * Zustand — und sie darf genau einen zweiten Versuch auslösen, keinen dritten.
 */
final class FritzAhaClientTest extends TestCase
{
    use ReadsRecordedResponses;

    private int $calls = 0;

    public function testItReadsTheDeviceList(): void
    {
        $client = $this->client([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            self::recorded('devicelist.xml'),
        ]);

        $list = $client->deviceList($this->credentials(), 10);

        self::assertSame('7.57', (string) $list['fwversion']);
        self::assertCount(3, $list->device);
    }

    public function testAnExpiredSessionLeadsToOneNewLoginAndOneRepetition(): void
    {
        $client = $this->client([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new MockResponse('', ['http_code' => 403]),
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            self::recorded('devicelist.xml'),
        ]);

        $list = $client->deviceList($this->credentials(), 10);

        self::assertCount(3, $list->device);
        self::assertSame(6, $this->calls);
    }

    public function testASessionRejectedTwiceIsNotTriedAThirdTime(): void
    {
        // Ohne diese Grenze liefe der Aufruf bei einem entzogenen Zugang endlos.
        $client = $this->client([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new MockResponse('', ['http_code' => 403]),
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new MockResponse('', ['http_code' => 403]),
        ]);

        try {
            $client->deviceList($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (UnexpectedResponseException) {
            self::assertSame(6, $this->calls);
        }
    }

    public function testATimeoutDuringACommandIsReportedAsSuch(): void
    {
        // Die Anmeldung stand bereits: Eine Zeitüberschreitung danach ist etwas anderes
        // als eine bei der Anmeldung, und der Aufrufer soll beides gleich einordnen.
        $client = $this->client([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new TransportTimeout('Zeit abgelaufen.'),
        ]);

        try {
            $client->deviceList($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (TimeoutException $exception) {
            self::assertTrue($exception->isRetryable());
        }
    }

    public function testAnInterruptedCommandIsReportedAsUnreachable(): void
    {
        $client = $this->client([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new TransportException('Kein Weg dorthin.'),
        ]);

        try {
            $client->deviceList($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (NotReachableException $exception) {
            self::assertTrue($exception->isRetryable());
        }
    }

    public function testAnErrorStatusIsReportedAndNotParsed(): void
    {
        $client = $this->client([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new MockResponse('Innerer Fehler', ['http_code' => 500]),
        ]);

        try {
            $client->deviceList($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (UnexpectedResponseException $exception) {
            self::assertSame(500, $exception->context()['status'] ?? null);
        }
    }

    public function testTheSessionIdNeverAppearsInAnError(): void
    {
        $client = $this->client([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new MockResponse('', ['http_code' => 500]),
        ]);

        try {
            $client->deviceList($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (UnexpectedResponseException $exception) {
            $written = $exception->getMessage().print_r($exception->context(), true);

            self::assertStringNotContainsString('1a2b3c4d5e6f7788', $written);
            self::assertStringNotContainsString('geheim', $written);
        }
    }

    public function testTheSessionIdDoesNotTravelWithATransportFailure(): void
    {
        // Der HTTP-Client nennt in seiner Meldung die aufgerufene Adresse — samt Kennung.
        // Weitergereicht stünde sie mit der Ausnahme im Protokoll.
        $client = $this->client([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new TransportException('Kein Weg zu "http://anlage.example/webservices/homeautoswitch.lua?sid=1a2b3c4d5e6f7788&switchcmd=getdevicelistinfos".'),
        ]);

        try {
            $client->deviceList($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (NotReachableException $exception) {
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('1a2b3c4d5e6f7788', $exception->getMessage().print_r($exception->context(), true));
            self::assertStringContainsString('homeautoswitch.lua', (string) ($exception->context()['reason'] ?? ''));
        }
    }

    /**
     * @param list<MockResponse|\Throwable> $responses ein Wurf steht für einen Aufruf, der gar
     *                                                nicht erst ankommt
     */
    private function client(array $responses): FritzAhaClient
    {
        $http = new MockHttpClient(function () use ($responses): MockResponse {
            $response = $responses[$this->calls] ?? throw new \LogicException('Es wurde öfter gefragt als geantwortet.');
            ++$this->calls;

            if ($response instanceof \Throwable) {
                throw $response;
            }

            return $response;
        });

        return new FritzAhaClient($http, new FritzSessionManager($http, new MockClock()));
    }

    private function credentials(): Credentials
    {
        return new Credentials('http://anlage.example', 'monitor', 'geheim');
    }
}
