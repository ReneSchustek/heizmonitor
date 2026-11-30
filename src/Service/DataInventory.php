<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Repository\DailyStatisticRepository;
use App\Scheduler\MaintenanceSchedule;
use App\ValueObject\DatabaseMoment;
use App\ValueObject\DataStock;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Was der Datenbestand über sich sagt.
 *
 * Die Warnung ist der Kern. Ein stehengebliebener Verbraucher fällt sonst erst auf,
 * wenn Monate später ein Diagramm Lücken hat — dann sind die Rohdaten unter Umständen
 * schon abgelaufen. Liegt die letzte Verdichtung über einen Tag zurück, steht das hier.
 */
final readonly class DataInventory
{
    /** Ab hier ist die Verdichtung überfällig: Sie läuft nachts, also täglich. */
    private const string STALE_AFTER = '-1 day';

    public function __construct(
        private Connection $database,
        private DailyStatisticRepository $statistics,
        private ClockInterface $clock,
    ) {
    }

    public function of(Property $property): DataStock
    {
        $row = $this->database->fetchAssociative(
            'SELECT COUNT(*) AS total, MIN(m.measured_at) AS oldest, MAX(m.measured_at) AS newest
             FROM app_measurement m
             JOIN app_smart_home_device d ON d.id = m.device_id
             JOIN app_smart_home_connection c ON c.id = d.connection_id AND c.property_id = :property',
            ['property' => (int) $property->getId()],
        );

        $lastAggregation = $this->statistics->lastComputedAt($property);

        // Nie verdichtet zählt ab dem Tag, an dem die ältesten Werte es hätten sein müssen.
        $oldest = DatabaseMoment::orNull($row['oldest'] ?? null);
        $due = $this->clock->now()->modify(self::STALE_AFTER);
        $stale = ($lastAggregation ?? $oldest ?? $due) < $due;

        return new DataStock(
            (int) ($row['total'] ?? 0),
            $oldest,
            DatabaseMoment::orNull($row['newest'] ?? null),
            $this->bytes(),
            $lastAggregation,
            $stale,
            $this->nextPrune($property),
        );
    }

    /**
     * Der belegte Platz der Messwerttabelle samt ihrer Indizes.
     *
     * Die Zahl gilt der ganzen Tabelle und nicht dem einzelnen Objekt: Postgres misst
     * Dateien, nicht Zeilenherkunft. Die Oberfläche sagt das dazu, statt eine
     * aufgeteilte Zahl zu erfinden.
     */
    private function bytes(): int
    {
        return (int) $this->database->fetchOne("SELECT pg_total_relation_size('app_measurement')");
    }

    /**
     * Der nächste geplante Löschlauf. Bei unbegrenzter Aufbewahrung steht keiner an —
     * der Lauf käme zwar, hätte aber nichts zu tun.
     */
    private function nextPrune(Property $property): ?\DateTimeImmutable
    {
        if (Property::RETENTION_UNLIMITED === $property->getRetention()) {
            return null;
        }

        $now = $this->clock->now();
        $today = $now->modify(MaintenanceSchedule::PRUNE_AT);

        return $today > $now ? $today : $today->modify('+1 day');
    }
}
