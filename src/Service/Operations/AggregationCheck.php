<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\Service\SettingService;
use App\ValueObject\OperationReading;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Ob die Verdichtung nachkommt.
 *
 * Ein unverdichteter Tag ist kein verlorener Tag — aber ein wachsender Rückstand ist ein
 * Vorbote. Die Rohdaten dürfen erst gelöscht werden, wenn sie verdichtet sind; bleibt die
 * Verdichtung stehen, wächst die Messwerttabelle, bis der Platz knapp wird.
 *
 * Gefragt wird nach dem ältesten unverdichteten Tag und nicht nach der Anzahl: Ein
 * Rückstand von drei Tagen ist etwas anderes als drei Lücken aus dem letzten Jahr.
 */
final readonly class AggregationCheck implements OperationCheck
{
    /** Nach wie vielen Tagen Rückstand die Verdichtung als überfällig gilt. */
    public const string OVERDUE = 'operations.aggregation_overdue_days';

    public function __construct(
        private Connection $database,
        private SettingService $settings,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'aggregation';
    }

    public function position(): int
    {
        return 40;
    }

    public function inspect(): OperationReading
    {
        $oldest = $this->oldestUnaggregated();
        $allowed = max(1, $this->settings->getInt(self::OVERDUE));

        if (!$oldest instanceof \DateTimeImmutable) {
            return new OperationReading(
                $this->key(),
                FindingSeverity::Normal,
                'operations.aggregation.current',
                ['operations.aggregation.last_run' => $this->lastRun()],
            );
        }

        $days = (int) $oldest->diff($this->clock->now())->days;

        return new OperationReading(
            $this->key(),
            $days > $allowed ? FindingSeverity::Remarkable : FindingSeverity::Normal,
            $this->translator->trans('operations.days', ['%count%' => $days]),
            [
                // Ein Kalendertag: Er wird in keine Zeitzone gerechnet.
                'operations.aggregation.oldest' => (string) \IntlDateFormatter::formatObject(
                    $oldest,
                    [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE],
                    $this->translator->getLocale(),
                ),
                'operations.aggregation.last_run' => $this->lastRun(),
            ],
            $days > $allowed ? 'operations.aggregation.overdue' : null,
        );
    }

    /**
     * Der älteste Tag, für den Messwerte vorliegen, aber kein Tageswert.
     *
     * Der angebrochene Tag zählt nicht mit: Er wird verdichtet, wenn er vorbei ist.
     */
    private function oldestUnaggregated(): ?\DateTimeImmutable
    {
        $found = $this->database->fetchOne(
            'SELECT min(tag) FROM (
                SELECT DISTINCT date_trunc(\'day\', m.measured_at) AS tag FROM app_measurement m
                WHERE m.measured_at < date_trunc(\'day\', CAST(:now AS timestamptz))
            ) AS tage
            WHERE NOT EXISTS (SELECT 1 FROM app_daily_statistic s WHERE s.day = tage.tag::date)',
            ['now' => $this->clock->now()->format('Y-m-d H:i:sP')],
        );

        // Die Zeitzone steht ausdrücklich dabei: Was ohne Angabe aus der Datenbank kommt,
        // läse PHP in der Zeitzone des Servers.
        return \is_string($found) ? new \DateTimeImmutable($found, new \DateTimeZone('UTC')) : null;
    }

    private function lastRun(): \DateTimeImmutable|string
    {
        $found = $this->database->fetchOne('SELECT max(computed_at) FROM app_daily_statistic');

        return \is_string($found) ? new \DateTimeImmutable($found, new \DateTimeZone('UTC')) : '—';
    }
}
