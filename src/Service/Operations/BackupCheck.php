<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\Service\Backup\BackupService;
use App\Service\SettingService;
use App\ValueObject\OperationReading;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Wann zuletzt gesichert wurde.
 *
 * Eine Sicherung, die es nicht gibt, hilft im Ernstfall nicht — und eine von vor einem
 * halben Jahr fast ebenso wenig. Deshalb steht hier das Alter und nicht nur ein Haken.
 *
 * Gelesen wird der Dateiname. Er trägt Umfang und Zeitpunkt; dafür muss kein Archiv
 * geöffnet werden, und die Übersicht bleibt billig.
 */
final readonly class BackupCheck implements OperationCheck
{
    /** Wie alt die letzte Sicherung in Tagen höchstens sein darf, bevor sie als zu alt gilt. */
    public const string AGE = 'operations.backup_age_days';

    /** Der Aufbau des Dateinamens: `sicherung-<umfang>-<datum>-<zeit>.zip`. */
    private const string PATTERN = '/^sicherung-(?<scope>[a-z-]+)-(?<day>\d{4}-\d{2}-\d{2})-(?<time>\d{6})\./';

    public function __construct(
        private BackupService $backups,
        private SettingService $settings,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'backup';
    }

    public function position(): int
    {
        return 80;
    }

    public function inspect(): OperationReading
    {
        $latest = $this->backups->existing()[0] ?? null;
        $moment = null === $latest ? null : $this->momentOf($latest);

        if (!$moment instanceof \DateTimeImmutable) {
            return new OperationReading($this->key(), FindingSeverity::Remarkable, '—', [], 'operations.backup.none');
        }

        $days = (int) $moment->diff($this->clock->now())->days;
        $allowed = max(1, $this->settings->getInt(self::AGE));

        return new OperationReading(
            $this->key(),
            $days > $allowed ? FindingSeverity::Remarkable : FindingSeverity::Normal,
            $this->translator->trans('operations.days', ['%count%' => $days]),
            [
                'operations.backup.file' => (string) $latest,
                'operations.backup.created' => $moment,
            ],
            $days > $allowed ? 'operations.backup.old' : null,
        );
    }

    /**
     * Der Zeitpunkt aus dem Dateinamen — oder nichts, wenn er nicht danach aussieht.
     */
    private function momentOf(string $name): ?\DateTimeImmutable
    {
        if (1 !== preg_match(self::PATTERN, $name, $parts)) {
            return null;
        }

        $moment = \DateTimeImmutable::createFromFormat('Y-m-d His', $parts['day'].' '.$parts['time']);

        return false === $moment ? null : $moment;
    }
}
