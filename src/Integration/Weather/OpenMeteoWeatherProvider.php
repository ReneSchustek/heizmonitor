<?php

declare(strict_types=1);

namespace App\Integration\Weather;

use App\Port\Dto\WeatherDay;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\TimeoutException;
use App\Port\Exception\UnexpectedResponseException;
use App\Port\WeatherProviderInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Tageswerte aus dem Archiv von Open-Meteo.
 *
 * Ohne Schlüssel, ohne Konto, ohne Kosten — und mit historischen Tagen, ohne die ein
 * Vorjahresvergleich nicht nachzuholen wäre.
 *
 * Der Anbietername verlässt diesen Ordner nicht. Alles außerhalb kennt nur
 * `WeatherProviderInterface`; ein zweiter Dienst tauscht diese Klasse aus und sonst nichts.
 *
 * Koordinaten sind ein persönliches Datum. Sie stehen in der Anfrage und in keiner
 * Ausnahme: Die Fehlermeldungen dieser Klasse nennen den Zeitraum und den Dienst, nie den
 * Ort. Ein Protokolleintrag mit den Koordinaten einer Wohnung ist eine Anschrift.
 *
 * Ein Tag ohne Wert entsteht nicht. Wo das Archiv nichts liefert, fehlt der Tag; ein
 * erfundener Mittelwert stünde später in einer Auswertung, die Verbrauch gegen Temperatur
 * stellt.
 */
final readonly class OpenMeteoWeatherProvider implements WeatherProviderInterface
{
    private const string ENDPOINT = 'https://archive-api.open-meteo.com/v1/archive';

    /** Zwanzig Sekunden. Das Archiv antwortet in aller Regel in unter zwei. */
    private const int TIMEOUT = 20;

    public function __construct(
        private HttpClientInterface $client,
    ) {
    }

    public function name(): string
    {
        return 'Open-Meteo';
    }

    public function timeout(): int
    {
        return self::TIMEOUT;
    }

    /**
     * @return list<WeatherDay>
     */
    public function fetchDaily(\DateTimeImmutable $from, \DateTimeImmutable $until, string $location): array
    {
        return $this->readDays($this->request($from, $until, $location), $from, $until);
    }

    /**
     * @return array<string, mixed>
     */
    private function request(\DateTimeImmutable $from, \DateTimeImmutable $until, string $location): array
    {
        [$latitude, $longitude] = $this->coordinatesOf($location, $from, $until);

        try {
            $response = $this->client->request('GET', self::ENDPOINT, [
                'timeout' => self::TIMEOUT,
                'query' => [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'start_date' => $from->format('Y-m-d'),
                    'end_date' => $until->format('Y-m-d'),
                    'daily' => 'temperature_2m_mean,temperature_2m_min,temperature_2m_max',
                    // Die Tage laufen in UTC, wie alles, was die Anwendung speichert.
                    'timezone' => 'UTC',
                ],
            ]);

            if ($response->getStatusCode() >= 400) {
                throw new UnexpectedResponseException('Der Wetterdienst hat den Abruf abgewiesen.', $this->context($from, $until, ['status' => $response->getStatusCode()]));
            }

            return $response->toArray(false);
        } catch (TimeoutExceptionInterface $exception) {
            throw new TimeoutException('Der Wetterdienst hat nicht rechtzeitig geantwortet.', $this->context($from, $until), $exception);
        } catch (TransportExceptionInterface $exception) {
            throw new NotReachableException('Der Wetterdienst ist nicht erreichbar.', $this->context($from, $until), $exception);
        } catch (DecodingExceptionInterface $exception) {
            throw new UnexpectedResponseException('Die Antwort des Wetterdienstes war nicht lesbar.', $this->context($from, $until), $exception);
        }
    }

    /**
     * Die Tageswerte aus der Antwort.
     *
     * Ein Tag entsteht nur, wenn alle drei Temperaturen dastehen. Das Archiv liefert
     * für die jüngsten Tage gelegentlich Lücken; ein Mittel ohne Minimum wäre ein halber
     * Tag, und in einer Auswertung sähe er aus wie ein ganzer.
     *
     * @param array<string, mixed> $payload
     *
     * @return list<WeatherDay>
     */
    private function readDays(array $payload, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $daily = $payload['daily'] ?? null;

        if (!\is_array($daily) || !\is_array($daily['time'] ?? null)) {
            throw new UnexpectedResponseException('Der Wetterdienst hat keine Tageswerte geliefert.', $this->context($from, $until));
        }

        $days = [];

        foreach (array_values($daily['time']) as $index => $date) {
            $day = $this->dayFrom($daily, $index, (string) $date);

            if ($day instanceof WeatherDay) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * @param array<string, mixed> $daily
     */
    private function dayFrom(array $daily, int $index, string $date): ?WeatherDay
    {
        $mean = $this->numberAt($daily, 'temperature_2m_mean', $index);
        $minimum = $this->numberAt($daily, 'temperature_2m_min', $index);
        $maximum = $this->numberAt($daily, 'temperature_2m_max', $index);
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));

        if (null === $mean || null === $minimum || null === $maximum || false === $day) {
            return null;
        }

        return new WeatherDay($day, $minimum, $maximum, $mean, $this->name());
    }

    /**
     * @param array<string, mixed> $daily
     */
    private function numberAt(array $daily, string $key, int $index): ?float
    {
        $series = $daily[$key] ?? null;

        if (!\is_array($series)) {
            return null;
        }

        $value = array_values($series)[$index] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Die Koordinaten aus der Ortsangabe: „52.52,13.405".
     *
     * @return array{0: string, 1: string}
     */
    private function coordinatesOf(string $location, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $parts = array_map(trim(...), explode(',', $location));

        if (2 !== \count($parts) || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
            // Ohne den Ort in der Meldung: Er wäre eine Anschrift im Protokoll.
            throw new UnexpectedResponseException('Der Ort ist kein Koordinatenpaar.', $this->context($from, $until));
        }

        return [$parts[0], $parts[1]];
    }

    /**
     * Der Zusammenhang einer Ausnahme — ohne den Ort.
     *
     * @param array<string, string|int> $extra
     *
     * @return array<string, string|int>
     */
    private function context(\DateTimeImmutable $from, \DateTimeImmutable $until, array $extra = []): array
    {
        return [
            'provider' => $this->name(),
            'from' => $from->format('Y-m-d'),
            'until' => $until->format('Y-m-d'),
            ...$extra,
        ];
    }
}
