<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\Service\SettingService;
use App\ValueObject\OperationReading;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Wie viel Platz noch da ist — und wie lange er reicht.
 *
 * Die Restlaufzeit ist die eigentliche Auskunft. „Noch 4 GB frei" sagt wenig; „bei
 * diesem Wachstum noch elf Tage" sagt, wann jemand etwas tun muss.
 *
 * Das Wachstum wird aus der Messreihe geschätzt, nicht gemessen: Die Anzahl der Zeilen
 * des letzten Tages, mal der durchschnittlichen Zeilenbreite. Das ist grob und für diese
 * Frage genau genug — eine Schätzung, die als Schätzung dasteht.
 */
final readonly class DiskCheck implements OperationCheck
{
    /** Ab welchem freien Anteil in Prozent es eng wird. */
    public const string FREE = 'operations.disk_free_percent';

    /** Ein Gigabyte. */
    private const float GIGABYTE = 1073741824.0;

    public function __construct(
        private Connection $database,
        private SettingService $settings,
        #[Autowire('%kernel.project_dir%')]
        private string $directory,
        private TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'disk';
    }

    public function position(): int
    {
        return 90;
    }

    public function inspect(): OperationReading
    {
        $free = disk_free_space($this->directory);
        $total = disk_total_space($this->directory);

        if (false === $free || false === $total || $total <= 0.0) {
            return new OperationReading($this->key(), FindingSeverity::Info, '—', [], 'operations.disk.unknown');
        }

        $share = $free / $total * 100.0;
        $growth = $this->growthPerDay();

        return new OperationReading(
            $this->key(),
            $this->severityOf($share),
            \sprintf('%.1F GB', $free / self::GIGABYTE),
            [
                'operations.disk.share' => \sprintf('%d %%', (int) round($share)),
                'operations.disk.growth' => $this->megabytes($growth),
                'operations.disk.remaining' => $this->remaining($free, $growth),
            ],
            $share < $this->settings->getInt(self::FREE) ? 'operations.disk.tight' : null,
        );
    }

    private function severityOf(float $share): FindingSeverity
    {
        $threshold = (float) $this->settings->getInt(self::FREE);

        return match (true) {
            // Kritisch ab der halben Schwelle. Gewählter Richtwert, nicht gemessen.
            $share < $threshold / 2 => FindingSeverity::Critical,
            $share < $threshold => FindingSeverity::Remarkable,
            default => FindingSeverity::Normal,
        };
    }

    /**
     * Das geschätzte Wachstum je Tag in Byte.
     */
    private function growthPerDay(): float
    {
        try {
            $rows = (float) $this->database->fetchOne(
                "SELECT COUNT(*) FROM app_measurement WHERE measured_at >= now() - interval '1 day'",
            );
            $width = (float) $this->database->fetchOne(
                "SELECT COALESCE(sum(avg_width), 0) FROM pg_stats WHERE tablename = 'app_measurement'",
            );
        } catch (DbalException) {
            return 0.0;
        }

        return $rows * max($width, 1.0);
    }

    /**
     * Wie viele Tage der freie Platz bei diesem Wachstum noch reicht.
     */
    private function remaining(float $free, float $growth): string
    {
        if ($growth <= 0.0) {
            return '—';
        }

        return $this->translator->trans('operations.days', ['%count%' => (int) floor($free / $growth)]);
    }

    private function megabytes(float $bytes): string
    {
        return \sprintf('%.1F MB', $bytes / 1048576.0);
    }
}
