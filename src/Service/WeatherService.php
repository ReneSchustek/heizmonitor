<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\WeatherMeasurement;
use App\Port\Dto\WeatherDay;
use App\Port\Exception\IntegrationException;
use App\Port\WeatherProviderInterface;
use App\Repository\WeatherMeasurementRepository;
use App\ValueObject\WeatherSummary;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Wetterdaten eines Objekts — abrufen, ablegen, zusammenfassen.
 *
 * Wetter ist optional. Keine Kernfunktion hängt davon ab. Ein ausgefallener Wetterdienst
 * beeinträchtigt weder Messung noch Steuerung; der Fehlschlag wird protokolliert, und die
 * wetterabhängigen Anzeigen bleiben leer, statt eine Ersatztemperatur zu erfinden.
 *
 * Ohne Koordinaten kein Abruf. Der Standort einer Wohnung ist ein persönliches Datum; er
 * wird von Hand eingetragen und nie hergeleitet.
 *
 * Die Koordinaten erscheinen in keinem Protokolleintrag. Sie sind eine Anschrift.
 *
 * Ein Tag wird genau einmal geführt. Ein erneuter Abruf ersetzt den Wert und vermerkt
 * das, statt eine zweite Zeile über denselben Tag anzulegen.
 */
final readonly class WeatherService
{
    public function __construct(
        private WeatherProviderInterface $provider,
        private WeatherMeasurementRepository $measurements,
        private DegreeDays $degreeDays,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Holt die Tageswerte eines Zeitraums und legt sie ab.
     *
     * @return int wie viele Tage entstanden oder ersetzt wurden; -1 bei einem Fehlschlag
     */
    public function fetch(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $until): int
    {
        $location = $property->location();

        if (null === $location) {
            return 0;
        }

        try {
            $days = $this->provider->fetchDaily($from, $until, $location);
        } catch (IntegrationException $exception) {
            // Ohne den Ort: Er wäre eine Anschrift im Protokoll. Und ohne Weiterwerfen: Ein
            // ausgefallener Wetterdienst darf nichts weiter beeinträchtigen.
            $this->logger->warning('Wetterabruf für {property} fehlgeschlagen: {reason}', [
                'property' => $property->getName(),
                'reason' => $exception->getMessage(),
                'provider' => $this->provider->name(),
            ]);

            return -1;
        }

        return $this->store($property, $days);
    }

    /**
     * Holt den Vortag — der Lauf, den der Zeitplan jede Nacht anstößt.
     */
    public function fetchYesterday(Property $property): int
    {
        $yesterday = $this->clock->now()->modify('-1 day')->setTime(0, 0);

        return $this->fetch($property, $yesterday, $yesterday);
    }

    /**
     * Das Wetter einer Abrechnungsperiode.
     */
    public function forPeriod(BillingPeriod $period): WeatherSummary
    {
        return $this->between($period->getProperty(), $period->getStartsOn(), $period->getEndsOn());
    }

    /**
     * Das Wetter zwischen zwei Tagen, beide eingeschlossen.
     */
    public function between(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $until): WeatherSummary
    {
        return new WeatherSummary(
            $this->measurements->findBetween($property, $from, $until),
            (int) $from->setTime(0, 0)->diff($until->setTime(0, 0))->days + 1,
            $this->degreeDays->heatingLimit(),
            $this->degreeDays->reference(),
        );
    }

    /**
     * Der Anteil der Heizgradtage bis zum Stichtag an denen der ganzen Periode.
     *
     * Die Zahl, die die wetterbereinigte Hochrechnung braucht. Sie entsteht nur, wenn
     * beide Zeiträume vollständig erfasst sind: Ein Anteil aus einer halben Reihe sähe
     * genauso überzeugend aus wie ein belastbarer.
     */
    public function degreeDayShare(BillingPeriod $period, ?\DateTimeImmutable $until): ?float
    {
        if (!$until instanceof \DateTimeImmutable) {
            return null;
        }

        $whole = $this->forPeriod($period);
        $elapsed = $this->between($period->getProperty(), $period->getStartsOn(), $until);

        if (!$whole->isComplete() || !$elapsed->isComplete() || $whole->degreeDays() <= 0.0) {
            return null;
        }

        // Die sechs Stellen sind ein Richtwert, nicht gemessen.
        return round($elapsed->degreeDays() / $whole->degreeDays(), 6);
    }

    /**
     * Legt die abgerufenen Tage ab — neu oder als Ersatz.
     *
     * @param list<WeatherDay> $days
     */
    private function store(Property $property, array $days): int
    {
        $moment = $this->clock->now();
        $touched = [];

        foreach ($days as $day) {
            $touched[] = $this->measurementFor($property, $day, $moment);
        }

        $this->measurements->saveAll($touched);

        return \count($touched);
    }

    private function measurementFor(Property $property, WeatherDay $day, \DateTimeImmutable $moment): WeatherMeasurement
    {
        $existing = $this->measurements->findDay($property, $day->date);

        if ($existing instanceof WeatherMeasurement) {
            $existing->replaceWith($day->mean, $day->minimum, $day->maximum, $day->source, $moment);
            $measurement = $existing;
        } else {
            $measurement = new WeatherMeasurement($property, $day->date, $day->mean, $day->minimum, $day->maximum, $day->source, $moment);
        }

        $measurement->setDegreeDays(
            $this->degreeDays->forDay($day->mean),
            $this->degreeDays->heatingLimit(),
            $this->degreeDays->reference(),
        );

        return $measurement;
    }
}
