<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Fritz;

use App\Enum\Capability;
use App\Integration\Fritz\FritzAhaClient;
use App\Integration\Fritz\FritzCapabilities;
use App\Integration\Fritz\FritzHolidayCalendar;
use App\Integration\Fritz\FritzRestClient;
use App\Integration\Fritz\FritzSessionManager;
use App\Integration\Fritz\FritzSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Port\Dto\Credentials;
use App\Port\Dto\VacationChange;
use App\Port\Exception\MissingCapabilityException;
use App\Port\Exception\UnexpectedResponseException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Der Urlaubszeitraum über die REST-Schnittstelle der Box.
 *
 * Der Zeitraum der Box ist heilig. Sie führt eigene Urlaube, die hier niemand angelegt
 * hat; jeder Test prüft deshalb auch, was mit ihnen geschieht.
 */
final class FritzHolidayTest extends TestCase
{
    use ReadsRecordedResponses;

    /** Der Zeitraum, den die Aufzeichnung als fremden Urlaub führt: 20. bis 26. Dezember. */
    private const array FOREIGN = ['startTime' => 509760, 'endTime' => 518400, 'deleteAfterEndActive' => false];

    /** Der eigene Urlaub vom 2. März 9 Uhr bis 9. März 10 Uhr, in der Schreibweise der Box. */
    private const array OURS = ['startTime' => 88380, 'endTime' => 98520, 'deleteAfterEndActive' => false];

    /** @var list<array{method: string, url: string, headers: list<string>, body: string}> */
    private array $requested = [];

    private int $calls = 0;

    public function testAVacationIsAddedNextToTheForeignOne(): void
    {
        $outcome = $this->provider([
            self::recorded('unit-thermostat.json'),
            new MockResponse(''),
            $this->unit([self::FOREIGN, self::OURS], 16.0),
        ])->execute($this->enter(16.0));

        self::assertTrue($outcome->successful);

        $put = $this->requested[3];
        self::assertSame('PUT', $put['method']);
        self::assertStringEndsWith('/api/v0/smarthome/configuration/units/00000%200000001', $put['url']);
        self::assertContains('Authorization: AVM-SID 1a2b3c4d5e6f7788', $put['headers']);
        self::assertSame(
            ['interfaces' => ['thermostatInterface' => ['holidayPeriods' => [
                'periods' => [self::FOREIGN, self::OURS],
                'temperature' => ['mode' => 'temperature', 'celsius' => 16.0],
            ]]]],
            json_decode($put['body'], true),
        );
    }

    public function testAForeignHolidayTemperatureIsNotChanged(): void
    {
        $outcome = $this->provider([self::recorded('unit-thermostat.json')])->execute($this->enter(14.0));

        // Eine Temperatur gilt für alle Zeiträume des Thermostats: Sie umzustellen änderte
        // einen Urlaub, den hier niemand angelegt hat. Geschrieben wird nichts.
        self::assertFalse($outcome->successful);
        self::assertSame('control.problem.vacation_temperature', $outcome->message);
        self::assertCount(3, $this->requested);
    }

    public function testFourPeriodsAreAllTheBoxHolds(): void
    {
        $full = [
            ['startTime' => 1440, 'endTime' => 2880],
            ['startTime' => 4320, 'endTime' => 5760],
            ['startTime' => 7200, 'endTime' => 8640],
            ['startTime' => 10080, 'endTime' => 11520],
        ];

        $outcome = $this->provider([$this->unit($full, 16.0)])->execute($this->enter(16.0));

        self::assertFalse($outcome->successful);
        self::assertSame('control.problem.vacation_full', $outcome->message);
    }

    public function testWithdrawingLeavesTheForeignPeriodAndItsTemperature(): void
    {
        $outcome = $this->provider([
            $this->unit([self::FOREIGN, self::OURS], 16.0),
            new MockResponse(''),
            self::recorded('unit-thermostat.json'),
        ])->execute($this->withdraw());

        self::assertTrue($outcome->successful);
        self::assertSame(
            ['interfaces' => ['thermostatInterface' => ['holidayPeriods' => [
                'periods' => [self::FOREIGN],
                'temperature' => ['mode' => 'temperature', 'celsius' => 16.0],
            ]]]],
            json_decode($this->requested[3]['body'], true),
        );
    }

    public function testWithdrawingTheLastPeriodSendsNoTemperature(): void
    {
        $this->provider([
            $this->unit([self::OURS], 16.0),
            new MockResponse(''),
            $this->unit([], null),
        ])->execute($this->withdraw());

        self::assertSame(
            ['interfaces' => ['thermostatInterface' => ['holidayPeriods' => ['periods' => []]]]],
            json_decode($this->requested[3]['body'], true),
        );
    }

    public function testWithdrawingWhatIsGoneIsASuccessWithoutWriting(): void
    {
        // Der zweite Versuch nach einem Zeitüberschreiten: Die Box hatte schon ausgetragen.
        $outcome = $this->provider([self::recorded('unit-thermostat.json')])->execute($this->withdraw());

        self::assertTrue($outcome->successful);
        self::assertCount(3, $this->requested);
    }

    public function testWhatTheBoxDoesNotKeepIsNotASuccess(): void
    {
        $outcome = $this->provider([
            self::recorded('unit-thermostat.json'),
            new MockResponse(''),
            self::recorded('unit-thermostat.json'),
        ])->execute($this->enter(16.0));

        self::assertFalse($outcome->successful);
        self::assertSame('control.problem.not_applied', $outcome->message);
    }

    public function testADeviceWithoutAThermostatTakesNoHoliday(): void
    {
        $this->expectException(MissingCapabilityException::class);

        $this->provider([self::recorded('unit-socket.json')])->execute($this->enter(16.0));
    }

    public function testLessThanAnHourIsRefusedWithoutAsking(): void
    {
        $short = VacationChange::enter($this->at('2026-03-02 09:10'), $this->at('2026-03-02 09:50'), 16.0);

        $outcome = $this->provider([])->execute(new ControlAction('00000 0000001', Capability::VacationWrite, $short, 'Urlaub'));

        self::assertFalse($outcome->successful);
        self::assertSame('control.problem.vacation_too_short', $outcome->message);
        self::assertSame([], $this->requested);
    }

    public function testAMissingRightIsNamedAfterOneNewLogin(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('FRITZ!Box Einstellungen');

        // Die erste 403 kann eine abgelaufene Sitzung sein; nach der neuen Anmeldung bleibt
        // nur das fehlende Recht.
        $this->provider([
            new MockResponse('', ['http_code' => 403]),
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new MockResponse('', ['http_code' => 403]),
        ])->execute($this->enter(16.0));
    }

    public function testAMissingRightReportedAsBadRequestIsNamedToo(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('FRITZ!Box Einstellungen');

        // So antwortet FRITZ!OS 8.25, mit 400 statt 403.
        $refusal = '{"errors":[{"message":"permission denied: /api/v0/smarthome/configuration/units/00000 0000001","code":3001}]}';

        $this->provider([
            new MockResponse($refusal, ['http_code' => 400]),
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            new MockResponse($refusal, ['http_code' => 400]),
        ])->execute($this->enter(16.0));
    }

    public function testAnExpiredSessionReportedAsBadRequestLogsInAgain(): void
    {
        $outcome = $this->provider([
            new MockResponse('{"errors":[{"message":"permission denied","code":3001}]}', ['http_code' => 400]),
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            self::recorded('unit-thermostat.json'),
        ])->execute($this->withdraw());

        self::assertTrue($outcome->successful);
    }

    public function testAnyOtherBadRequestStaysARejection(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('abgewiesen');

        $this->provider([
            new MockResponse('{"errors":[{"message":"invalid","code":1001}]}', ['http_code' => 400]),
        ])->execute($this->enter(16.0));
    }

    public function testAnOlderBoxWithoutTheInterfaceSaysSo(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('8.20');

        $this->provider([new MockResponse('', ['http_code' => 404])])->execute($this->enter(16.0));
    }

    private function enter(float $celsius): ControlAction
    {
        return new ControlAction(
            '00000 0000001',
            Capability::VacationWrite,
            VacationChange::enter($this->at('2026-03-02 09:00'), $this->at('2026-03-09 10:00'), $celsius),
            'Urlaub',
        );
    }

    private function withdraw(): ControlAction
    {
        return new ControlAction(
            '00000 0000001',
            Capability::VacationWrite,
            VacationChange::withdraw($this->at('2026-03-02 09:00'), $this->at('2026-03-09 10:00'), 16.0),
            'Urlaub',
        );
    }

    /**
     * Die Aufzeichnung mit anderen Zeiträumen — so, wie die Box nach einer Änderung antwortet.
     *
     * @param list<array<string, int|bool>> $periods
     */
    private function unit(array $periods, ?float $celsius): MockResponse
    {
        $content = file_get_contents(\dirname(__DIR__, 3).'/Fixtures/Fritz/unit-thermostat.json');
        self::assertIsString($content);

        /** @var array{interfaces: array{thermostatInterface: array<string, mixed>}} $unit */
        $unit = json_decode($content, true, 64, \JSON_THROW_ON_ERROR);
        $holidays = ['periods' => $periods];

        if (null !== $celsius) {
            $holidays['temperature'] = ['celsius' => $celsius, 'mode' => 'temperature'];
        }

        $unit['interfaces']['thermostatInterface']['holidayPeriods'] = $holidays;

        return new MockResponse(json_encode($unit, \JSON_THROW_ON_ERROR));
    }

    /**
     * @param list<MockResponse> $answers die Antworten nach der Anmeldung
     */
    private function provider(array $answers): FritzSmartHomeProvider
    {
        $responses = [self::recorded('challenge-pbkdf2.xml'), self::recorded('session-granted.xml'), ...$answers];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($responses): MockResponse {
            $response = $responses[$this->calls] ?? throw new \LogicException('Es wurde öfter gefragt als geantwortet.');
            ++$this->calls;

            /** @var list<string> $headers */
            $headers = $options['headers'] ?? [];
            $this->requested[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => \is_string($options['body'] ?? null) ? $options['body'] : ''];

            return $response;
        });

        $sessions = new FritzSessionManager($client, new MockClock());
        $provider = new FritzSmartHomeProvider(
            new FritzAhaClient($client, $sessions),
            new FritzHolidayCalendar(new FritzRestClient($client, $sessions), new MockClock()),
            new FritzCapabilities(),
            new MockClock(),
            10,
        );

        $provider->useCredentials(new Credentials('http://anlage.example', 'monitor', 'geheim'));

        return $provider;
    }

    private function at(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, new \DateTimeZone('Europe/Berlin'));
    }
}
