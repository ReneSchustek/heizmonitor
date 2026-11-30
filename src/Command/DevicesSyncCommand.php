<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\SmartHomeConnection;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceSynchronisation;
use App\Service\DryRun;
use App\ValueObject\DeviceSyncReport;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gleicht die übernommenen Geräte mit dem ab, was die Anlagen melden.
 *
 * Ein Teilfehler wird als Teilfehler gemeldet. Läuft der Abgleich über mehrere
 * Verbindungen und scheitert eine davon, steht das im Ergebnis. Eine pauschale
 * Erfolgsmeldung verschwiege die Verbindung, um die sich jemand kümmern muss.
 */
#[AsCommand(name: 'app:devices:sync', description: 'Gleicht die Geräte mit den Anlagen ab und meldet, was sich geändert hat.')]
final class DevicesSyncCommand
{
    public function __construct(
        private readonly DryRun $dryRun,
        private readonly SmartHomeConnectionRepository $connections,
        private readonly DeviceSynchronisation $synchronisation,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Kennung einer einzelnen Verbindung; ohne Angabe alle aktiven')]
        ?int $connection = null,
        #[Option(description: 'Nur zeigen, was geschähe — geschrieben wird nichts')]
        bool $dryRun = false,
    ): int {
        if (!$dryRun) {
            return $this->perform($io, $connection);
        }

        $io->note($this->translator->trans('console.devices_sync.dry_run'));

        return $this->dryRun->of(fn (): int => $this->perform($io, $connection));
    }

    private function perform(
        SymfonyStyle $io,
        #[Argument(description: 'Kennung einer einzelnen Verbindung; ohne Angabe alle aktiven')]
        ?int $connection = null,
    ): int {
        $connections = $this->chosen($connection);

        if ([] === $connections) {
            $io->warning($this->translator->trans('console.devices_sync.no_connection'));

            return Command::SUCCESS;
        }

        $failed = 0;

        foreach ($connections as $each) {
            $failed += $this->syncOne($io, $each);
        }

        if ($failed > 0) {
            $io->error($this->translator->trans('console.devices_sync.failed', [
                '%failed%' => $failed,
                '%total%' => \count($connections),
            ]));

            return Command::FAILURE;
        }

        $io->success($this->translator->trans('console.devices_sync.done', ['%count%' => \count($connections)]));

        return Command::SUCCESS;
    }

    /**
     * @return int 1, wenn diese Verbindung nicht erreichbar war
     */
    private function syncOne(SymfonyStyle $io, SmartHomeConnection $connection): int
    {
        $io->section($connection->getName());

        try {
            $this->report($io, $this->synchronisation->synchronise($connection));
        } catch (\RuntimeException $exception) {
            $io->warning($this->translator->trans('console.devices_sync.unreachable', ['%reason%' => $exception->getMessage()]));

            return 1;
        }

        return 0;
    }

    private function report(SymfonyStyle $io, DeviceSyncReport $report): void
    {
        if ($report->isEmpty()) {
            $io->text($this->translator->trans('console.devices_sync.nothing'));

            return;
        }

        foreach ($report->appeared as $candidate) {
            $io->text($this->translator->trans('console.devices_sync.appeared', [
                '%name%' => $candidate->name,
                '%id%' => $candidate->externalId,
            ]));
        }

        foreach ($report->missing as $device) {
            $io->text($this->translator->trans('console.devices_sync.missing', ['%name%' => $device->getName()]));
        }

        foreach ($report->renamed as $rename) {
            $io->text($this->translator->trans('console.devices_sync.renamed', [
                '%name%' => $rename->device->getName(),
                '%now%' => $rename->providerName,
            ]));
        }

        foreach ($report->changed as $change) {
            $io->text($this->translator->trans('console.devices_sync.changed', [
                '%name%' => $change->device->getName(),
                '%added%' => \count($change->added),
                '%removed%' => \count($change->removed),
            ]));
        }
    }

    /**
     * @return list<SmartHomeConnection>
     */
    private function chosen(?int $id): array
    {
        if (null === $id) {
            return array_values(array_filter(
                $this->connections->findAll(),
                static fn (SmartHomeConnection $connection): bool => $connection->shouldBePolled(),
            ));
        }

        $connection = $this->connections->find($id);

        return null === $connection ? [] : [$connection];
    }
}
