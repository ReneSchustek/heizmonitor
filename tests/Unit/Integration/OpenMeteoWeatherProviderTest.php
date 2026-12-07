<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration;

use App\Integration\Weather\OpenMeteoWeatherProvider;
use App\Port\Exception\IntegrationException;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\UnexpectedResponseException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Die Anbindung an das Wetterarchiv.
 *
 * Ein Tag ohne Wert entsteht nicht. Wo das Archiv nichts liefert, fehlt der Tag; ein
 * erfundener Mittelwert stünde später in einer Auswertung, die Verbrauch gegen Temperatur
 * stellt.
 *
 * Die Koordinaten stehen in keiner Ausnahme. Sie sind eine Anschrift; eine Fehlermeldung
 * mit dem Standort einer Wohnung landet im Protokoll und bleibt dort.
 */
final class OpenMeteoWeatherProviderTest extends TestCase
{
    public function testTheDaysComeBackWithTheirThreeTemperatures(): void
    {
        $provider = $this->provider(new JsonMockResponse([
            'daily' => [
                'time' => ['2026-01-10', '2026-01-11'],
                'temperature_2m_mean' => [2.4, -1.2],
                'temperature_2m_min' => [-0.5, -5.0],
                'temperature_2m_max' => [5.1, 1.8],
            ],
        ]));

        $days = $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-11'), '52.52,13.405');

        self::assertCount(2, $days);
        self::assertSame('2026-01-10', $days[0]->date->format('Y-m-d'));
        self::assertSame(2.4, $days[0]->mean);
        self::assertSame(-0.5, $days[0]->minimum);
        self::assertSame(5.1, $days[0]->maximum);
        self::assertSame('Open-Meteo', $days[0]->source);
        self::assertSame(-1.2, $days[1]->mean);
    }

    public function testADayWithoutAllThreeValuesIsLeftOut(): void
    {
        $provider = $this->provider(new JsonMockResponse([
            'daily' => [
                'time' => ['2026-01-10', '2026-01-11'],
                'temperature_2m_mean' => [2.4, null],
                'temperature_2m_min' => [-0.5, -5.0],
                'temperature_2m_max' => [5.1, 1.8],
            ],
        ]));

        $days = $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-11'), '52.52,13.405');

        self::assertCount(1, $days);
        self::assertSame('2026-01-10', $days[0]->date->format('Y-m-d'));
    }

    public function testAMalformedSeriesLeavesTheDayOut(): void
    {
        // Was der Dienst nicht als Reihe liefert, ergibt keinen Tag — und keinen
        // erfundenen Mittelwert.
        $provider = $this->provider(new JsonMockResponse([
            'daily' => [
                'time' => ['2026-01-10'],
                'temperature_2m_mean' => 'kaputt',
                'temperature_2m_min' => [-0.5],
                'temperature_2m_max' => [5.1],
            ],
        ]));

        self::assertSame([], $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-10'), '52.52,13.405'));
    }

    public function testAnAnswerWithoutDailyValuesIsRefused(): void
    {
        $provider = $this->provider(new JsonMockResponse(['error' => true]));

        $this->expectException(UnexpectedResponseException::class);

        $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-11'), '52.52,13.405');
    }

    public function testAnAnswerThatIsNoJsonIsRefused(): void
    {
        $provider = $this->provider(new MockResponse('<html>Wartung</html>'));

        $this->expectException(UnexpectedResponseException::class);

        $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-11'), '52.52,13.405');
    }

    public function testAnErrorStatusIsRefused(): void
    {
        $provider = $this->provider(new MockResponse('', ['http_code' => 500]));

        $this->expectException(UnexpectedResponseException::class);

        $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-11'), '52.52,13.405');
    }

    public function testAnUnreachableServiceIsReported(): void
    {
        $provider = new OpenMeteoWeatherProvider(new MockHttpClient(static function (): never {
            throw new TransportException('Kein Netz.');
        }));

        $this->expectException(NotReachableException::class);

        $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-11'), '52.52,13.405');
    }

    public function testALocationThatIsNoCoordinatePairIsRefused(): void
    {
        $provider = $this->provider(new JsonMockResponse([]));

        $this->expectException(UnexpectedResponseException::class);

        $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-11'), 'Berlin');
    }

    public function testNoExceptionCarriesTheCoordinates(): void
    {
        // Der Standort einer Wohnung ist eine Anschrift. Er gehört in keine Meldung, die
        // später im Protokoll steht.
        $provider = $this->provider(new MockResponse('', ['http_code' => 500]));

        try {
            $provider->fetchDaily($this->day('2026-01-10'), $this->day('2026-01-11'), '52.52,13.405');
            self::fail('Der Abruf hätte scheitern müssen.');
        } catch (IntegrationException $exception) {
            $dumped = $exception->getMessage().'|'.implode('|', array_map(strval(...), $exception->context()));

            self::assertStringNotContainsString('52.52', $dumped);
            self::assertStringNotContainsString('13.405', $dumped);
        }
    }

    public function testTheProviderNamesItselfAndItsLimit(): void
    {
        $provider = $this->provider(new JsonMockResponse([]));

        self::assertSame('Open-Meteo', $provider->name());
        self::assertGreaterThan(0, $provider->timeout());
    }

    private function provider(MockResponse $response): OpenMeteoWeatherProvider
    {
        return new OpenMeteoWeatherProvider(new MockHttpClient($response));
    }

    private function day(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }
}
