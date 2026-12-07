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
use App\Port\Exception\MissingCapabilityException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Exception\TimeoutException as TransportTimeout;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Die Anbindung als Ganzes, gegen aufgezeichnete Antworten.
 *
 * Der Verbindungstest wird in allen vier Ausgängen geprüft: Er ist die einzige Auskunft,
 * die ein Benutzer über eine Anlage bekommt, die er nicht sieht.
 */
final class FritzSmartHomeProviderTest extends TestCase
{
    use ReadsRecordedResponses;

    /** @var list<string> */
    private array $requested = [];

    private int $calls = 0;

    public function testAWorkingConnectionReportsFirmwareAndDeviceCount(): void
    {
        $check = $this->provider($this->loginThen(self::recorded('devicelist.xml')))->testConnection();

        self::assertTrue($check->successful);
        self::assertSame('connection.test.ok', $check->message);
        self::assertSame(['7.57', '3'], $check->notes);
    }

    public function testARejectedLoginIsDistinguishableAndNotWorthRepeating(): void
    {
        $check = $this->provider($this->responses([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-rejected.xml'),
        ]))->testConnection();

        self::assertFalse($check->successful);
        self::assertSame('connection.test.rejected', $check->message);
        self::assertFalse($check->retryable);
    }

    public function testATimeoutIsDistinguishableAndWorthRepeating(): void
    {
        $client = new MockHttpClient(static function (): never {
            throw new TransportTimeout('Zeit abgelaufen.');
        });

        $check = $this->provider($client)->testConnection();

        self::assertFalse($check->successful);
        self::assertSame('connection.test.timeout', $check->message);
        self::assertTrue($check->retryable);
    }

    public function testAnUnreachableSystemIsDistinguishable(): void
    {
        $client = new MockHttpClient(static function (): never {
            throw new TransportException('Kein Weg dorthin.');
        });

        $check = $this->provider($client)->testConnection();

        self::assertFalse($check->successful);
        self::assertSame('connection.test.unreachable', $check->message);
        self::assertTrue($check->retryable);
    }

    public function testAnUnexpectedAnswerIsDistinguishable(): void
    {
        $check = $this->provider($this->responses([
            new MockResponse('<html>Anmeldeseite', ['http_code' => 200]),
        ]))->testConnection();

        self::assertFalse($check->successful);
        self::assertSame('connection.test.unexpected', $check->message);
        self::assertFalse($check->retryable);
    }

    public function testDiscoveryNamesEveryDeviceWithItsCapabilities(): void
    {
        $candidates = $this->provider($this->loginThen(self::recorded('devicelist.xml')))->discover();

        self::assertCount(3, $candidates);
        self::assertSame('Regler Nord', $candidates[0]->name);
        self::assertContains(Capability::TemperatureWrite, $candidates[0]->capabilities);
        self::assertContains(Capability::SwitchWrite, $candidates[2]->capabilities);
    }

    public function testAWindowContactIsOneDeviceWithStateAndBattery(): void
    {
        $candidates = $this->provider($this->loginThen(self::recorded('devicelist-fensterkontakt.xml')))->discover();

        // Gerät und Einheit der Box sind in der Anwendung ein Kontakt, geführt unter der Einheit.
        self::assertCount(2, $candidates);
        self::assertSame('00000 0000010-1', $candidates[1]->externalId);
        self::assertSame('Fenster Arbeitszimmer', $candidates[1]->name);
        self::assertSame([Capability::WindowRead, Capability::BatteryRead], $candidates[1]->capabilities);
        self::assertSame([], $candidates[1]->unknown);
        self::assertSame('03.58', $candidates[1]->firmware);
    }

    public function testAWindowContactReportsItsStateWithTheMomentOfTheChange(): void
    {
        $readings = $this->provider($this->loginThen(self::recorded('devicelist-fensterkontakt.xml')))->readAll();

        self::assertCount(2, $readings);
        self::assertSame('00000 0000010-1', $readings[1]->externalId);
        self::assertSame([Capability::BatteryRead->value => 90, Capability::WindowRead->value => true], $readings[1]->values);
        self::assertSame(1795337211, $readings[1]->changedAt[Capability::WindowRead->value]->getTimestamp());
        // Der Regler daneben meldet seinen eigenen Fenstermodus, unabhängig vom Kontakt.
        self::assertFalse($readings[0]->values[Capability::WindowRead->value]);
    }

    public function testPreheatingIsReadWhereTheRegulatorReportsIt(): void
    {
        $content = (string) file_get_contents(\dirname(__DIR__, 3).'/Fixtures/Fritz/devicelist-fensterkontakt.xml');
        $content = str_replace('<windowopenactiv>0</windowopenactiv>', '<windowopenactiv>0</windowopenactiv><adaptiveHeatingRunning>1</adaptiveHeatingRunning>', $content);
        $readings = $this->provider($this->loginThen(new MockResponse($content)))->readAll();

        self::assertTrue($readings[0]->values[Capability::PreheatRead->value]);
    }

    public function testAnUnknownContactStateIsNoValue(): void
    {
        $content = (string) file_get_contents(\dirname(__DIR__, 3).'/Fixtures/Fritz/devicelist-fensterkontakt.xml');
        $readings = $this->provider($this->loginThen(new MockResponse(str_replace('<state>1</state>', '<state></state>', $content))))->readAll();

        self::assertSame([Capability::BatteryRead->value => 90], $readings[1]->values);
        self::assertSame([], $readings[1]->changedAt);
    }

    public function testADeviceThatIsNotThereGetsNoInventedValues(): void
    {
        // Angezeigt wird nur, was das Gerät tatsächlich liefert. Ein abwesendes Gerät
        // liefert nichts — es fehlt in der Antwort und bekommt keine Ersatzwerte.
        $readings = $this->provider($this->loginThen(self::recorded('devicelist.xml')))->readAll();

        self::assertCount(2, $readings);
        self::assertSame('00000 0000001', $readings[0]->externalId);
        self::assertSame(20.5, $readings[0]->values[Capability::TemperatureRead->value]);
        self::assertSame(21.0, $readings[0]->values[Capability::TemperatureTarget->value]);
        self::assertSame(82, $readings[0]->values[Capability::BatteryRead->value]);
        self::assertFalse($readings[0]->values[Capability::WindowRead->value]);
    }

    public function testAnOffRegulatorReportsAStateAndNoTemperature(): void
    {
        // Die Box meldet für „Aus" den Sonderwert 253. Halbiert ergäbe er 126,5 Grad — eine
        // Zahl, die aussieht wie eine Messung und durch jede Auswertung wandert: Sollwert,
        // Abweichung, Zeit über Soll, und in die Ableitung der Heizintervalle.
        $readings = $this->provider($this->loginThen(self::recorded('devicelist-abgeschaltet.xml')))->readAll();

        self::assertArrayNotHasKey(Capability::TemperatureTarget->value, $readings[0]->values);
        self::assertSame('off', $readings[0]->values[Capability::ModeRead->value]);

        // Was er wirklich misst, meldet er weiterhin.
        self::assertSame(24.7, $readings[0]->values[Capability::TemperatureRead->value]);
    }

    public function testAPermanentlyOnRegulatorReportsNoTemperatureEither(): void
    {
        // 254 heißt „dauerhaft an". Die Anwendung führt dafür keine Betriebsart — dann
        // entsteht eben keine. Geraten wird nichts.
        $readings = $this->provider($this->loginThen(self::recorded('devicelist-abgeschaltet.xml')))->readAll();

        self::assertArrayNotHasKey(Capability::TemperatureTarget->value, $readings[1]->values);
        self::assertArrayNotHasKey(Capability::ModeRead->value, $readings[1]->values);
        self::assertSame(23.1, $readings[1]->values[Capability::TemperatureRead->value]);
    }

    public function testAnUndocumentedTargetBecomesNoTemperature(): void
    {
        // Außerhalb von 8 bis 28 Grad und ohne bekannten Zustand ist die Zahl etwas, das die
        // Anbindung nicht kennt. Halbiert sähe sie aus wie eine Temperatur.
        $readings = $this->provider($this->loginThen(self::recorded('devicelist-unbekannt.xml')))->readAll();

        self::assertArrayNotHasKey(Capability::TemperatureTarget->value, $readings[0]->values);
        self::assertArrayNotHasKey(Capability::TemperatureTarget->value, $readings[1]->values);
        self::assertSame(21.5, $readings[0]->values[Capability::TemperatureRead->value]);
    }

    public function testARealTargetTemperatureStillArrives(): void
    {
        // Die Gegenprobe: Ein Regler mit echtem Sollwert liefert ihn unverändert.
        $readings = $this->provider($this->loginThen(self::recorded('devicelist.xml')))->readAll();

        self::assertSame(21.0, $readings[0]->values[Capability::TemperatureTarget->value]);
        self::assertArrayNotHasKey(Capability::ModeRead->value, $readings[0]->values);
    }

    public function testATargetTemperatureIsSentInHalfDegrees(): void
    {
        $provider = $this->provider($this->loginThen(new MockResponse('1')));

        $outcome = $provider->execute(new ControlAction('00000 0000001', Capability::TemperatureWrite, 21.5, 'von Hand'));

        self::assertTrue($outcome->successful);
        self::assertStringContainsString('param=43', $this->requested[2]);
    }

    public function testATargetOutsideTheRangeIsClampedInsteadOfRejectedByTheSystem(): void
    {
        $provider = $this->provider($this->loginThen(new MockResponse('1')));

        $provider->execute(new ControlAction('00000 0000001', Capability::TemperatureWrite, 3.0, 'von Hand'));

        self::assertStringContainsString('param=16', $this->requested[2]);
    }

    public function testSwitchingOffUsesItsOwnCommand(): void
    {
        $provider = $this->provider($this->loginThen(new MockResponse('0')));

        $provider->execute(new ControlAction('00000 0000003', Capability::SwitchWrite, false, 'von Hand'));

        self::assertStringContainsString('setswitchoff', $this->requested[2]);
    }

    public function testACapabilityWithoutACommandIsRefused(): void
    {
        // Vor jedem Steuerbefehl wird geprüft, ob er überhaupt vorgesehen ist — sonst
        // schickte die Anwendung Befehle, die kein Gerät kennt.
        $provider = $this->provider($this->responses([]));

        $this->expectException(MissingCapabilityException::class);

        $provider->execute(new ControlAction('00000 0000001', Capability::ValveRead, 1, 'von Hand'));
    }

    public function testWithoutCredentialsNothingIsSent(): void
    {
        $provider = new FritzSmartHomeProvider(
            new FritzAhaClient($this->responses([]), new FritzSessionManager($this->responses([]), new MockClock())),
            new FritzHolidayCalendar(new FritzRestClient($this->responses([]), new FritzSessionManager($this->responses([]), new MockClock())), new MockClock()),
            new FritzCapabilities(),
            new MockClock(),
            10,
        );

        $this->expectException(\LogicException::class);

        $provider->discover();
    }

    public function testItNamesItselfAndItsTimeLimit(): void
    {
        $provider = $this->provider($this->responses([]));

        self::assertSame(FritzSmartHomeProvider::KIND, $provider->kind());
        self::assertSame(10, $provider->timeout());
        self::assertNotSame('', $provider->name());
    }

    private function provider(MockHttpClient $client): FritzSmartHomeProvider
    {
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

    private function loginThen(MockResponse $response): MockHttpClient
    {
        return $this->responses([
            self::recorded('challenge-pbkdf2.xml'),
            self::recorded('session-granted.xml'),
            $response,
        ]);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function responses(array $responses): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url) use ($responses): MockResponse {
            $response = $responses[$this->calls] ?? throw new \LogicException('Es wurde öfter gefragt als geantwortet.');
            $this->requested[] = $url;
            ++$this->calls;

            return $response;
        });
    }
}
