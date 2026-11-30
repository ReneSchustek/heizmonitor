<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Enum\PeriodPreset;
use App\ValueObject\AnalysisPeriod;
use App\ValueObject\LocalMidnight;
use Symfony\Component\Clock\ClockInterface;

/**
 * Baut Zeiträume — samt ihrem Vorzeitraum.
 *
 * Die Zeitzone kommt vom Objekt. In UTC gerechnet begänne „heute" für ein Haus in
 * Berlin im Sommer um zwei Uhr nachts, und ein Monat schnitte zwei Nächte an.
 *
 * Der Vorzeitraum wird hier bestimmt und nicht in der Ansicht. Sonst verglichen zwei
 * Auswertungen derselben Anwendung gegen zwei verschiedene Vergangenheiten.
 */
final readonly class AnalysisPeriods
{
    public const PeriodPreset DEFAULT = PeriodPreset::Last7Days;

    public function __construct(
        private BillingPeriods $billing,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Der Zeitraum aus der Adresszeile. Was sich nicht lesen lässt, führt auf die Vorgabe
     * und nicht auf eine Fehlerseite: Eine Adresse aus einem alten Lesezeichen soll etwas
     * zeigen.
     *
     * @param array<string, mixed> $query
     */
    public function fromQuery(Property $property, array $query, bool $hasBillingPeriods = false): AnalysisPeriod
    {
        $preset = PeriodPreset::tryFrom(\is_string($query['zeitraum'] ?? null) ? $query['zeitraum'] : '');

        if (null === $preset || ($preset->needsBillingPeriod() && !$hasBillingPeriods)) {
            $preset = self::DEFAULT;
        }

        if (PeriodPreset::Custom !== $preset) {
            return $this->of($property, $preset);
        }

        $zone = new \DateTimeZone($property->getTimezone());
        $from = $this->day($query['von'] ?? null, $zone);
        $until = $this->day($query['bis'] ?? null, $zone)?->modify('+1 day');

        return null === $from || null === $until || $until <= $from
            ? $this->of($property, self::DEFAULT)
            : $this->custom($from, $until);
    }

    public function of(Property $property, PeriodPreset $preset): AnalysisPeriod
    {
        $zone = new \DateTimeZone($property->getTimezone());
        $now = $this->clock->now()->setTimezone($zone);
        $today = $now->setTime(0, 0);

        return match ($preset) {
            PeriodPreset::Today => $this->shifted($preset, $today, $today->modify('+1 day'), '-1 day'),
            PeriodPreset::Yesterday => $this->shifted($preset, $today->modify('-1 day'), $today, '-1 day'),
            PeriodPreset::Last24Hours => $this->shifted($preset, $now->modify('-24 hours'), $now, '-24 hours'),
            PeriodPreset::Last7Days => $this->shifted($preset, $today->modify('-6 days'), $today->modify('+1 day'), '-7 days'),
            PeriodPreset::Last30Days => $this->shifted($preset, $today->modify('-29 days'), $today->modify('+1 day'), '-30 days'),
            PeriodPreset::CurrentMonth => $this->currentMonth($now),
            PeriodPreset::LastMonth => $this->wholeMonth($now->modify('first day of last month')->setTime(0, 0)),
            PeriodPreset::CurrentYear => $this->currentYear($now),
            PeriodPreset::BillingYear => $this->billingYear($property, $preset),
            PeriodPreset::PreviousBillingYear => $this->billingYear($property, $preset),
            // Die freie Wahl entsteht aus zwei Datumsfeldern, nicht aus einer Vorgabe.
            PeriodPreset::Custom => $this->of($property, self::DEFAULT),
        };
    }

    /**
     * Ein Abrechnungsjahr als Auswertungszeitraum.
     *
     * Der Zeitraum kommt aus der Periode, nicht aus dem Kalender. Sein Vorzeitraum ist
     * die Periode davor — und nicht derselbe Zeitraum ein Jahr früher: Zwei
     * Abrechnungsperioden sind nicht zwangsläufig gleich lang.
     *
     * Ohne erfasste Periode gibt es kein Abrechnungsjahr. Die Auswahl blendet beide aus;
     * wer sie über die Adresszeile erzwingt, bekommt die Vorgabe statt einer Fehlerseite.
     */
    private function billingYear(Property $property, PeriodPreset $preset): AnalysisPeriod
    {
        $current = $this->billing->currentForProperty($property);
        $chosen = PeriodPreset::BillingYear === $preset ? $current : $this->billing->previousForProperty($property);

        if (null === $chosen) {
            return $this->of($property, self::DEFAULT);
        }

        $zone = $property->getTimezone();
        $before = $this->billing->before($chosen);

        return new AnalysisPeriod(
            $preset,
            LocalMidnight::of($chosen->getStartsOn(), $zone),
            LocalMidnight::of($chosen->endOfRange(), $zone),
            null === $before ? null : new AnalysisPeriod(
                PeriodPreset::PreviousBillingYear,
                LocalMidnight::of($before->getStartsOn(), $zone),
                LocalMidnight::of($before->endOfRange(), $zone),
            ),
        );
    }

    /**
     * Ob für dieses Objekt ein Abrechnungsjahr zur Auswahl steht.
     *
     * Ohne erfasste Periode wäre der Eintrag eine Schaltfläche ohne Zeitraum dahinter —
     * und ein Kalenderjahr an seiner Stelle wäre schlicht ein anderer Zeitraum.
     */
    public function hasBillingYear(Property $property): bool
    {
        return null !== $this->billing->currentForProperty($property);
    }

    /**
     * Ein frei gewählter Zeitraum. Sein Vorzeitraum ist der gleich lange davor — eine
     * andere Ordnung gibt es bei freier Wahl nicht.
     */
    public function custom(\DateTimeImmutable $from, \DateTimeImmutable $until): AnalysisPeriod
    {
        $length = $until->getTimestamp() - $from->getTimestamp();
        $before = $from->modify(\sprintf('-%d seconds', $length));

        return new AnalysisPeriod(
            PeriodPreset::Custom,
            $from,
            $until,
            new AnalysisPeriod(PeriodPreset::Custom, $before, $from),
        );
    }

    /**
     * Der laufende Monat, verglichen mit demselben Stück des Vormonats.
     *
     * Nicht mit dem ganzen Vormonat: Am 3. März stünden drei Tage gegen einen ganzen
     * Februar, und die Zahl darunter hieße „minus 90 Prozent". Am Monatsende sind beide
     * Zeiträume wieder gleich lang.
     */
    private function currentMonth(\DateTimeImmutable $now): AnalysisPeriod
    {
        $first = $now->modify('first day of this month')->setTime(0, 0);
        $until = $now->setTime(0, 0)->modify('+1 day');
        $elapsed = $until->getTimestamp() - $first->getTimestamp();

        $previousFirst = $first->modify('-1 month');
        $previousEnd = min($previousFirst->modify(\sprintf('+%d seconds', $elapsed)), $first);

        return new AnalysisPeriod(
            PeriodPreset::CurrentMonth,
            $first,
            $until,
            new AnalysisPeriod(PeriodPreset::LastMonth, $previousFirst, $previousEnd),
        );
    }

    /**
     * Ein ganzer Monat; sein Vorzeitraum ist der Monat davor — und nicht dieselbe Anzahl
     * Tage davor.
     */
    private function wholeMonth(\DateTimeImmutable $first): AnalysisPeriod
    {
        return new AnalysisPeriod(
            PeriodPreset::LastMonth,
            $first,
            $first->modify('+1 month'),
            new AnalysisPeriod(PeriodPreset::LastMonth, $first->modify('-1 month'), $first),
        );
    }

    /**
     * Das laufende Jahr, verglichen mit demselben Stück des Vorjahres.
     */
    private function currentYear(\DateTimeImmutable $now): AnalysisPeriod
    {
        $first = $now->modify('first day of january this year')->setTime(0, 0);
        $until = $now->setTime(0, 0)->modify('+1 day');

        return new AnalysisPeriod(
            PeriodPreset::CurrentYear,
            $first,
            $until,
            new AnalysisPeriod(PeriodPreset::CurrentYear, $first->modify('-1 year'), $until->modify('-1 year')),
        );
    }

    /**
     * Ein Zeitraum, dessen Vorzeitraum um einen festen Schritt davorliegt.
     */
    private function shifted(PeriodPreset $preset, \DateTimeImmutable $from, \DateTimeImmutable $until, string $step): AnalysisPeriod
    {
        return new AnalysisPeriod(
            $preset,
            $from,
            $until,
            new AnalysisPeriod($preset, $from->modify($step), $until->modify($step)),
        );
    }

    private function day(mixed $value, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        if (!\is_string($value)) {
            return null;
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);

        return false === $day ? null : $day;
    }
}
