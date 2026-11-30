<?php

declare(strict_types=1);

namespace App\Tests\Integration\Port;

use App\Enum\Capability;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Port\Exception\MissingCapabilityException;
use App\Port\Exception\NotReachableException;
use App\Service\Demo\DemoLandscape;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Gerätelandschaft aus Software.
 *
 * Sie muss zwei Dinge leisten, damit die Anwendung ohne Hardware entwickelt werden kann:
 * plausible Verläufe liefern und sich auf Wunsch danebenbenehmen.
 */
final class FakeSmartHomeProviderTest extends KernelTestCase
{
    public function testItFindsItsDevices(): void
    {
        self::bootKernel();

        $candidates = $this->provider()->discover();

        self::assertCount(4, $candidates);
        self::assertSame('Wohnzimmer', $candidates[0]->name);
    }

    public function testAnUnknownCapabilityIsCarriedAlongInsteadOfDropped(): void
    {
        self::bootKernel();

        $withUnknown = array_values(array_filter(
            $this->provider()->discover(),
            static fn ($candidate): bool => [] !== $candidate->unknown,
        ));

        // Ein neues Gerätemodell darf keinen Programmierschritt erzwingen: Was die
        // Anwendung nicht kennt, wird verzeichnet und nicht verworfen.
        self::assertCount(1, $withUnknown);
        self::assertSame(['humidity.read'], $withUnknown[0]->unknown);
    }

    public function testEveryDeviceReportsWhatItCanAndNothingElse(): void
    {
        self::bootKernel();

        $readings = $this->provider()->readAll();
        $socket = $readings[3];

        // Die Steckdose hat kein Thermometer — und meldet deshalb auch keine Temperatur,
        // nicht einmal eine Null.
        self::assertArrayNotHasKey(Capability::TemperatureRead->value, $socket->values);
        self::assertArrayHasKey(Capability::PowerRead->value, $socket->values);
    }

    public function testTheValveLeadsTheTemperature(): void
    {
        self::bootKernel();

        $readings = $this->provider()->readAll();
        $room = $readings[0];

        // Erst öffnet das Ventil, dann steigt die Temperatur. Genau diesen Zusammenhang
        // soll die Ableitung von Heizintervallen finden; an Zufallszahlen gäbe es nichts zu
        // finden.
        self::assertIsFloat($room->values[Capability::TemperatureRead->value]);
        self::assertIsInt($room->values[Capability::ValveRead->value]);
        self::assertNotSame(
            $this->valveAt('2026-01-15T03:00:00+00:00'),
            $this->valveAt('2026-01-15T15:00:00+00:00'),
        );
    }

    public function testTheTemperatureFollowsADailyCourse(): void
    {
        self::bootKernel();

        // Nachts kälter als am späten Nachmittag — und beides ohne Sprung dazwischen.
        self::assertLessThan($this->temperatureAt('2026-01-15T17:00:00+00:00'), $this->temperatureAt('2026-01-15T05:00:00+00:00'));
    }

    public function testASetTargetIsRememberedAndReported(): void
    {
        self::bootKernel();
        $provider = $this->provider();

        $outcome = $provider->execute(new ControlAction('fake-1', Capability::TemperatureWrite, 23.5, 'von Hand'));
        $readings = $provider->readAll();

        self::assertTrue($outcome->successful);
        self::assertSame(23.5, $readings[0]->values[Capability::TemperatureTarget->value]);
    }

    public function testACommandTheDeviceCannotDoIsRefused(): void
    {
        self::bootKernel();

        $this->expectException(MissingCapabilityException::class);

        // Die Steckdose kennt keine Solltemperatur.
        $this->provider()->execute(new ControlAction('fake-4', Capability::TemperatureWrite, 21.0, 'von Hand'));
    }

    public function testItCanMisbehaveOnRequest(): void
    {
        self::bootKernel();
        $provider = $this->provider();
        $provider->failWith(new NotReachableException('Die Box antwortet nicht.'));

        $check = $provider->testConnection();

        self::assertFalse($check->successful);
        self::assertStringContainsString('antwortet nicht', $check->message);
    }

    public function testAFailureReachesTheCaller(): void
    {
        self::bootKernel();
        $provider = $this->provider();
        $provider->failWith(new NotReachableException('Die Box antwortet nicht.'));

        $this->expectException(NotReachableException::class);

        $provider->discover();
    }

    public function testItSaysWhichKindOfConnectionItServes(): void
    {
        self::bootKernel();

        self::assertSame(FakeSmartHomeProvider::KIND, $this->provider()->kind());
    }

    public function testItCarriesATimeLimit(): void
    {
        self::bootKernel();

        // Ein Aufruf ohne Grenze bindet einen Arbeiter, bis jemand ihn abschießt.
        self::assertGreaterThan(0, $this->provider()->timeout());
    }

    private function temperatureAt(string $moment): float
    {
        $value = $this->providerAt($moment)->readAll()[0]->values[Capability::TemperatureRead->value];
        self::assertIsFloat($value);

        return $value;
    }

    private function valveAt(string $moment): int
    {
        $value = $this->providerAt($moment)->readAll()[0]->values[Capability::ValveRead->value];
        self::assertIsInt($value);

        return $value;
    }

    private function providerAt(string $moment): FakeSmartHomeProvider
    {
        return new FakeSmartHomeProvider(new class($moment) implements ClockInterface {
            public function __construct(private readonly string $moment)
            {
            }

            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable($this->moment);
            }

            public function sleep(float|int $seconds): void
            {
            }

            public function withTimeZone(\DateTimeZone|string $timezone): static
            {
                return $this;
            }
        }, $this->translator(), new DemoLandscape());
    }

    private function translator(): TranslatorInterface
    {
        self::bootKernel();

        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return $translator;
    }

    private function provider(): FakeSmartHomeProvider
    {
        $provider = static::getContainer()->get(FakeSmartHomeProvider::class);
        self::assertInstanceOf(FakeSmartHomeProvider::class, $provider);

        return $provider;
    }
}
