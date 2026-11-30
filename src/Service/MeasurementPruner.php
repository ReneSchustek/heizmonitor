<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Repository\DailyStatisticRepository;
use App\ValueObject\DatabaseMoment;
use App\ValueObject\PruneResult;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Löscht abgelaufene Rohdaten — und weigert sich, wenn er es nicht darf.
 *
 * Die Weigerung ist der eigentliche Zweck dieser Klasse. Ohne sie wäre die
 * Aufbewahrungsfrist ein Datenverlust mit Ankündigung: Was gelöscht ist, lässt sich nicht
 * nachverdichten. Fehlt für einen Tag im betroffenen Zeitraum die Verdichtung, läuft gar
 * nichts.
 *
 * Gelöscht wird in Stapeln. Eine einzige Anweisung über Millionen Zeilen hielte die
 * Tabelle für Minuten fest, und in dieser Zeit schriebe keine Abfrage einen Messwert.
 *
 * Die Frist gilt ausschließlich für Rohdaten. Tages- und Monatswerte bleiben; sie sind
 * der Grund, warum ein Jahresvergleich auch danach noch möglich ist.
 */
final readonly class MeasurementPruner
{
    /** So viele Zeilen je Durchgang. Genug, um voranzukommen, klein genug für kurze Sperren. */
    private const int BATCH = 5_000;

    public function __construct(
        private Connection $database,
        private DailyStatisticRepository $statistics,
        private SettingService $settings,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function prune(Property $property, bool $dryRun = false): PruneResult
    {
        $retention = $this->retentionOf($property);

        if (null === $retention) {
            return PruneResult::nothingToDo($property, PruneResult::UNLIMITED);
        }

        $zone = new \DateTimeZone($property->getTimezone());
        $cutoff = $this->clock->now()->setTimezone($zone)->sub($retention)->setTime(0, 0);
        $oldest = $this->oldestOf($property, $zone);

        if (null === $oldest || $oldest >= $cutoff) {
            return PruneResult::nothingToDo($property, PruneResult::NOTHING_EXPIRED);
        }

        $missing = $this->daysWithoutStatistic($property, $oldest, $cutoff);

        if ([] !== $missing) {
            // Lieber nichts löschen als etwas, das nicht verdichtet ist.
            return PruneResult::refused($property, $cutoff, \count($missing));
        }

        $candidates = $this->countBefore($property, $cutoff);

        if ($dryRun) {
            return PruneResult::planned($property, $cutoff, $candidates);
        }

        $started = microtime(true);
        $deleted = $this->deleteBefore($property, $cutoff);

        $this->logger->info('Rohdaten gelöscht: {deleted} Werte vor {cutoff} in {seconds} Sekunden.', [
            'property' => $property->getName(),
            'cutoff' => $cutoff->format('c'),
            'deleted' => $deleted,
            'seconds' => round(microtime(true) - $started, 3),
        ]);

        return PruneResult::done($property, $cutoff, $candidates, $deleted);
    }

    /**
     * Die Frist dieses Objekts, sonst die der Anwendung. `null` heißt: unbegrenzt.
     */
    private function retentionOf(Property $property): ?\DateInterval
    {
        $own = $property->getRetention();

        if (Property::RETENTION_UNLIMITED === $own) {
            return null;
        }

        return null === $own ? $this->settings->getDuration('retention.raw_data') : new \DateInterval($own);
    }

    /**
     * Die Tage im betroffenen Zeitraum, für die Messwerte, aber keine Verdichtung
     * vorliegen.
     *
     * @return list<string>
     */
    private function daysWithoutStatistic(Property $property, \DateTimeImmutable $from, \DateTimeImmutable $cutoff): array
    {
        $withData = $this->daysWithMeasurements($property, $cutoff);
        $aggregated = $this->statistics->daysWithin($property, $from, $cutoff);

        return array_values(array_diff($withData, $aggregated));
    }

    /**
     * @return list<string>
     */
    private function daysWithMeasurements(Property $property, \DateTimeImmutable $cutoff): array
    {
        $days = $this->database->fetchFirstColumn(
            'SELECT DISTINCT to_char(m.measured_at AT TIME ZONE :zone, \'YYYY-MM-DD\')
             FROM app_measurement m
             JOIN app_smart_home_device d ON d.id = m.device_id
             JOIN app_smart_home_connection c ON c.id = d.connection_id AND c.property_id = :property
             WHERE m.measured_at < CAST(:cutoff AS timestamptz)',
            [
                'zone' => $property->getTimezone(),
                'property' => (int) $property->getId(),
                'cutoff' => $cutoff->format('Y-m-d H:i:sP'),
            ],
        );

        return array_map(strval(...), $days);
    }

    private function oldestOf(Property $property, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        $oldest = $this->database->fetchOne(
            'SELECT MIN(m.measured_at)
             FROM app_measurement m
             JOIN app_smart_home_device d ON d.id = m.device_id
             JOIN app_smart_home_connection c ON c.id = d.connection_id AND c.property_id = :property',
            ['property' => (int) $property->getId()],
        );

        return DatabaseMoment::orNull($oldest)?->setTimezone($zone)->setTime(0, 0);
    }

    private function countBefore(Property $property, \DateTimeImmutable $cutoff): int
    {
        return (int) $this->database->fetchOne(
            'SELECT COUNT(*)
             FROM app_measurement m
             JOIN app_smart_home_device d ON d.id = m.device_id
             JOIN app_smart_home_connection c ON c.id = d.connection_id AND c.property_id = :property
             WHERE m.measured_at < CAST(:cutoff AS timestamptz)',
            ['property' => (int) $property->getId(), 'cutoff' => $cutoff->format('Y-m-d H:i:sP')],
        );
    }

    private function deleteBefore(Property $property, \DateTimeImmutable $cutoff): int
    {
        $deleted = 0;

        do {
            $removed = (int) $this->database->executeStatement(
                'DELETE FROM app_measurement
                 WHERE id IN (
                     SELECT m.id
                     FROM app_measurement m
                     JOIN app_smart_home_device d ON d.id = m.device_id
                     JOIN app_smart_home_connection c ON c.id = d.connection_id AND c.property_id = :property
                     WHERE m.measured_at < CAST(:cutoff AS timestamptz)
                     LIMIT :batch
                 )',
                [
                    'property' => (int) $property->getId(),
                    'cutoff' => $cutoff->format('Y-m-d H:i:sP'),
                    'batch' => self::BATCH,
                ],
            );

            $deleted += $removed;
        } while ($removed > 0);

        return $deleted;
    }
}
