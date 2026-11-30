<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Fritz;

use App\Integration\Fritz\FritzSessionManager;
use App\Port\Dto\Credentials;
use App\Port\Exception\AuthenticationFailedException;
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
 * Die Anmeldung an der Anlage, gegen aufgezeichnete Antworten.
 *
 * Gezählt werden die Aufrufe: Eine zwischengespeicherte Kennung, die trotzdem jedes Mal
 * neu erworben wird, fiele sonst nicht auf — sie funktionierte ja.
 */
final class FritzSessionManagerTest extends TestCase
{
    use ReadsRecordedResponses;

    private int $calls = 0;

    public function testItLogsInAndReturnsTheSessionId(): void
    {
        $manager = new FritzSessionManager($this->twoLogins(), new MockClock());

        self::assertSame('1a2b3c4d5e6f7788', $manager->sessionId($this->credentials(), 10));
        self::assertSame(2, $this->calls, 'Anmeldung sind zwei Aufrufe: Aufforderung und Antwort.');
    }

    public function testTheSessionIdIsKeptUntilItGrowsOld(): void
    {
        $clock = new MockClock('2026-01-01 12:00:00');
        $manager = new FritzSessionManager($this->twoLogins(), $clock);

        $manager->sessionId($this->credentials(), 10);
        $manager->sessionId($this->credentials(), 10);

        self::assertSame(2, $this->calls, 'Die zweite Anfrage nimmt die vorhandene Kennung.');

        // Eine Sekunde über der Lebensdauer der Kennung von zehn Minuten.
        $clock->sleep(601);
        $manager->sessionId($this->credentials(), 10);

        self::assertSame(4, $this->calls, 'Nach Ablauf wird neu angemeldet.');
    }

    public function testAForgottenSessionIsAcquiredAgain(): void
    {
        $manager = new FritzSessionManager($this->twoLogins(), new MockClock());

        $manager->sessionId($this->credentials(), 10);
        $manager->forget('http://anlage.example');
        $manager->sessionId($this->credentials(), 10);

        self::assertSame(4, $this->calls);
    }

    public function testTheOlderChallengeIsAnsweredAsWell(): void
    {
        $manager = new FritzSessionManager($this->responses([
            self::recorded('challenge-md5.xml'),
            self::recorded('session-granted.xml'),
        ]), new MockClock());

        self::assertSame('1a2b3c4d5e6f7788', $manager->sessionId($this->credentials(), 10));
    }

    public function testARejectedLoginIsNotRepeated(): void
    {
        // Ein falsches Kennwort wird beim zweiten Mal nicht richtig — und die Anlage sperrt
        // nach einigen Fehlversuchen für Minuten.
        $manager = new FritzSessionManager($this->rejectingLogin(), new MockClock());

        try {
            $manager->sessionId($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (AuthenticationFailedException) {
            self::assertSame(2, $this->calls);
        }
    }

    public function testARejectedLoginNamesNoPassword(): void
    {
        $manager = new FritzSessionManager($this->rejectingLogin(), new MockClock());

        try {
            $manager->sessionId($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (AuthenticationFailedException $exception) {
            self::assertStringNotContainsString('geheim', $exception->getMessage());
            self::assertStringNotContainsString('geheim', print_r($exception->context(), true));
            self::assertFalse($exception->isRetryable());
        }
    }

    public function testAMissingChallengeIsAnUnexpectedResponse(): void
    {
        $manager = new FritzSessionManager($this->responses([
            new MockResponse('<SessionInfo></SessionInfo>'),
        ]), new MockClock());

        $this->expectException(UnexpectedResponseException::class);

        $manager->sessionId($this->credentials(), 10);
    }

    public function testAnErrorStatusIsAnUnexpectedResponse(): void
    {
        $manager = new FritzSessionManager($this->responses([
            new MockResponse('', ['http_code' => 500]),
        ]), new MockClock());

        $this->expectException(UnexpectedResponseException::class);

        $manager->sessionId($this->credentials(), 10);
    }

    public function testATimeoutIsReportedAsSuch(): void
    {
        $client = new MockHttpClient(static function (): never {
            throw new TransportTimeout('Zeit abgelaufen.');
        });

        try {
            (new FritzSessionManager($client, new MockClock()))->sessionId($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (TimeoutException $exception) {
            self::assertTrue($exception->isRetryable());
        }
    }

    public function testAnUnreachableSystemIsReportedAsSuch(): void
    {
        $client = new MockHttpClient(static function (): never {
            throw new TransportException('Kein Weg dorthin.');
        });

        try {
            (new FritzSessionManager($client, new MockClock()))->sessionId($this->credentials(), 10);
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (NotReachableException $exception) {
            self::assertTrue($exception->isRetryable());
        }
    }

    private function twoLogins(): MockHttpClient
    {
        return $this->responses([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
        ]);
    }

    private function rejectingLogin(): MockHttpClient
    {
        return $this->responses([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-rejected.xml'),
        ]);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function responses(array $responses): MockHttpClient
    {
        return new MockHttpClient(function () use ($responses): MockResponse {
            $response = $responses[$this->calls] ?? throw new \LogicException('Es wurde öfter gefragt als geantwortet.');
            ++$this->calls;

            return $response;
        });
    }

    private function credentials(): Credentials
    {
        return new Credentials('http://anlage.example', 'monitor', 'geheim');
    }
}
