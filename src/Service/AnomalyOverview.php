<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Anomaly;
use App\Entity\Property;
use App\Enum\FindingSeverity;
use App\Repository\AnomalyRepository;
use App\ValueObject\AnomalyDay;
use App\ValueObject\AnomalyFilter;
use App\ValueObject\AnomalySummary;
use Symfony\Component\Clock\ClockInterface;

/**
 * Bereitet den Bestand für die Übersicht auf.
 *
 * Zahlen vor Liste. Wer die Seite öffnet, will zuerst wissen, ob etwas Schweres offen
 * ist — nicht, welche sechzig Zeilen es insgesamt gibt.
 *
 * Schwerste zuerst. Nach Datum sortiert stünde ein Hinweis von heute Morgen über einer
 * seit drei Tagen laufenden Störung.
 */
final readonly class AnomalyOverview
{
    /** So viele Tage zeigt der Verlauf höchstens — darüber wird die Kurve unlesbar. */
    private const int MAX_DAYS = 120;

    public function __construct(
        private AnomalyRepository $anomalies,
        private ClockInterface $clock,
    ) {
    }

    public function summarise(Property $property, AnomalyFilter $filter): AnomalySummary
    {
        $now = $this->clock->now();
        $found = $this->anomalies->findFiltered(
            $property,
            $filter->state,
            $filter->severity,
            $filter->room,
            $filter->since($now),
        );

        return new AnomalySummary(
            $this->sorted($found),
            $this->bySeverity($found),
            $this->perDay($found, $filter, $now->setTimezone(new \DateTimeZone($property->getTimezone()))),
            \count(array_filter($found, static fn (Anomaly $anomaly): bool => $anomaly->isOpen())),
        );
    }

    /**
     * @param list<Anomaly> $anomalies
     *
     * @return list<Anomaly>
     */
    private function sorted(array $anomalies): array
    {
        $weights = array_flip(array_map(
            static fn (FindingSeverity $severity): string => $severity->value,
            FindingSeverity::byWeight(),
        ));

        usort($anomalies, static function (Anomaly $left, Anomaly $right) use ($weights): int {
            return [$weights[$left->getSeverity()->value], $right->getStartedAt()]
                <=> [$weights[$right->getSeverity()->value], $left->getStartedAt()];
        });

        return $anomalies;
    }

    /**
     * @param list<Anomaly> $anomalies
     *
     * @return array<string, int>
     */
    private function bySeverity(array $anomalies): array
    {
        $counts = [];

        foreach (FindingSeverity::byWeight() as $severity) {
            $counts[$severity->value] = 0;
        }

        foreach ($anomalies as $anomaly) {
            $key = $anomaly->getSeverity()->value;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Der Verlauf: je Tag, wie viele Auffälligkeiten an ihm begannen.
     *
     * Tage ohne Befund stehen mit Null darin. Eine Kurve, die nur die Tage mit Befund
     * verbindet, sieht aus wie eine dauerhafte Störung.
     *
     * @param list<Anomaly> $anomalies
     *
     * @return list<AnomalyDay>
     */
    private function perDay(array $anomalies, AnomalyFilter $filter, \DateTimeImmutable $now): array
    {
        $counts = [];

        foreach ($anomalies as $anomaly) {
            $key = $anomaly->getStartedAt()->setTimezone($now->getTimezone())->format('Y-m-d');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $days = min($filter->days > 0 ? $filter->days : self::MAX_DAYS, self::MAX_DAYS);
        $day = $now->modify(\sprintf('-%d days', $days - 1));
        $series = [];

        for ($step = 0; $step < $days; ++$step) {
            $series[] = new AnomalyDay($day, $counts[$day->format('Y-m-d')] ?? 0);
            $day = $day->modify('+1 day');
        }

        return $series;
    }
}
