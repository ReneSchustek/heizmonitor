<?php

declare(strict_types=1);

namespace App\Integration\Fake;

use App\Port\Dto\WeatherDay;
use App\Port\Exception\IntegrationException;
use App\Port\WeatherProviderInterface;

/**
 * Wetter aus Software.
 *
 * Ein Jahresgang, kein Rauschen: Im Januar ist es kalt, im Juli warm, und dazwischen geht
 * es stetig. Auswertungen, die Verbrauch gegen Außentemperatur stellen, lassen sich nur an
 * einem solchen Verlauf erproben — an Zufallszahlen sähe jede Auswertung gleich sinnlos aus.
 *
 * Registriert ausschließlich in `dev` und `test`.
 *
 * Mengen, Beträge und Zeiten hier sind Beispielwerte.
 */
final class FakeWeatherProvider implements WeatherProviderInterface
{
    /** Mittelwert über das Jahr, in Grad. */
    private const float YEARLY_MEAN = 9.5;

    /** Abstand vom Mittelwert zum wärmsten und kältesten Tag. */
    private const float YEARLY_SWING = 9.0;

    /** Der kälteste Tag des Jahres, als Tag im Jahr. */
    private const int COLDEST_DAY = 20;

    private ?IntegrationException $failure = null;

    public function name(): string
    {
        return 'Attrappe Wetter';
    }

    public function timeout(): int
    {
        // Sekunden; die Attrappe wartet auf nichts, der Wert erfüllt nur die Schnittstelle.
        return 5;
    }

    public function failWith(?IntegrationException $failure): void
    {
        $this->failure = $failure;
    }

    /**
     * @return list<WeatherDay>
     */
    public function fetchDaily(\DateTimeImmutable $from, \DateTimeImmutable $until, string $location): array
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }

        $days = [];
        $day = $from->setTime(0, 0);
        $last = $until->setTime(0, 0);

        while ($day <= $last) {
            $mean = $this->meanOn($day);
            $days[] = new WeatherDay($day, round($mean - 3.5, 1), round($mean + 4.5, 1), round($mean, 1), $this->name());
            $day = $day->modify('+1 day');
        }

        return $days;
    }

    private function meanOn(\DateTimeImmutable $day): float
    {
        $dayOfYear = (int) $day->format('z');

        return self::YEARLY_MEAN - self::YEARLY_SWING * cos(2 * \M_PI * ($dayOfYear - self::COLDEST_DAY) / 365.0);
    }
}
