<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Entity\SmartHomeConnection;
use App\Enum\FindingSeverity;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\SettingService;
use App\ValueObject\Duration;
use App\ValueObject\OperationReading;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Wie lange der letzte Messwert her ist — die wichtigste Zahl dieser Übersicht.
 *
 * Der gefährlichste Zustand ist nicht der Absturz, sondern der stille Stillstand. Läuft
 * der Verbraucher nicht mehr, zeigt die Oberfläche weiterhin die zuletzt gespeicherten Werte,
 * und alles sieht in Ordnung aus. Erst Wochen später fällt die Lücke auf — dann, wenn sie
 * gebraucht wird.
 *
 * Verglichen wird mit dem erwarteten Takt, nicht mit einer festen Frist. Wer alle fünf
 * Minuten misst, hat nach einer Stunde ein Problem; wer stündlich misst, nicht.
 */
final readonly class CollectionCheck implements OperationCheck
{
    /** Nach wie vielen versäumten Takten der Stillstand gemeldet wird. */
    public const string MISSED = 'operations.collection_missed_cycles';

    /** Der eingestellte Takt der Abfrage. */
    private const string INTERVAL = 'polling.interval';

    public function __construct(
        private Connection $database,
        private SettingService $settings,
        private ClockInterface $clock,
        private SmartHomeConnectionRepository $connections,
    ) {
    }

    public function key(): string
    {
        return 'collection';
    }

    public function position(): int
    {
        return 30;
    }

    public function inspect(): OperationReading
    {
        $latest = $this->latest();
        $interval = $this->shortestInterval();
        $allowed = $interval * max(1, $this->settings->getInt(self::MISSED));

        if (!$latest instanceof \DateTimeImmutable) {
            // Ohne einen einzigen Messwert steht nichts still — es hat nur noch nichts
            // angefangen. Eine frische Installation ist kein Störfall.
            return new OperationReading($this->key(), FindingSeverity::Info, '—', $this->details($interval, null), 'operations.collection.never');
        }

        $age = $this->clock->now()->getTimestamp() - $latest->getTimestamp();

        return new OperationReading(
            $this->key(),
            $this->severityOf($age, $allowed),
            $this->minutes($age),
            $this->details($interval, $latest),
            $age > $allowed ? 'operations.collection.stalled' : null,
        );
    }

    /**
     * @return array<string, string|\DateTimeImmutable>
     */
    private function details(int $interval, ?\DateTimeImmutable $latest): array
    {
        return [
            'operations.collection.expected' => $this->minutes($interval),
            'operations.collection.latest' => $latest ?? '—',
        ];
    }

    /**
     * Der jüngste Messwert stammt von der Verbindung mit dem kürzesten Takt.
     */
    private function shortestInterval(): int
    {
        $fallback = $this->settings->getDuration(self::INTERVAL);
        $intervals = array_map(
            static fn (SmartHomeConnection $connection): int => Duration::seconds($connection->intervalOr($fallback)),
            array_filter($this->connections->findAll(), static fn (SmartHomeConnection $connection): bool => $connection->shouldBePolled()),
        );

        return [] === $intervals ? Duration::seconds($fallback) : min($intervals);
    }

    /**
     * Doppelt so alt wie erlaubt heißt: Es steht nicht nur, es steht schon eine Weile.
     */
    private function severityOf(int $age, int $allowed): FindingSeverity
    {
        return match (true) {
            $age > $allowed * 2 => FindingSeverity::Critical,
            $age > $allowed => FindingSeverity::Remarkable,
            default => FindingSeverity::Normal,
        };
    }

    private function minutes(int $seconds): string
    {
        return \sprintf('%d min', (int) round($seconds / 60));
    }

    private function latest(): ?\DateTimeImmutable
    {
        $found = $this->database->fetchOne('SELECT max(measured_at) FROM app_measurement');

        // Die Zeitzone steht ausdrücklich dabei: Was ohne Angabe aus der Datenbank kommt,
        // läse PHP in der Zeitzone des Servers.
        return \is_string($found) ? new \DateTimeImmutable($found, new \DateTimeZone('UTC')) : null;
    }
}
