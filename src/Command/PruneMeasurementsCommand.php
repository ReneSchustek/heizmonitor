<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PropertyRepository;
use App\Service\MeasurementPruner;
use App\ValueObject\PruneResult;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Löscht abgelaufene Rohdaten.
 *
 * Ein eigener Befehl und keine Nebenwirkung. Das Löschen von Rohdaten vernichtet Daten
 * unwiederbringlich und hat deshalb einen Namen, einen Probelauf und einen Protokolleintrag.
 *
 * Die Meldungen stehen im Übersetzungskatalog und nicht hier: Sie sagen dasselbe wie die
 * Anzeige, und zwei Fassungen desselben Satzes laufen nach der ersten Änderung auseinander.
 */
#[AsCommand(name: 'app:measurements:prune', description: 'Löscht Messwerte, deren Aufbewahrungsfrist abgelaufen ist.')]
final class PruneMeasurementsCommand
{
    public function __construct(
        private readonly PropertyRepository $properties,
        private readonly MeasurementPruner $pruner,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Nur nennen, was gelöscht würde')]
        bool $dryRun = false,
    ): int {
        $properties = $this->properties->findAll();

        if ([] === $properties) {
            $io->warning($this->translator->trans('prune.no_property'));

            return Command::SUCCESS;
        }

        $refused = 0;

        foreach ($properties as $property) {
            $refused += $this->report($io, $this->pruner->prune($property, $dryRun)) ? 0 : 1;
        }

        if ($refused > 0) {
            // Kein pauschales „fertig": Wie viele Objekte übersprungen wurden, steht dabei.
            $io->error($this->translator->trans('prune.refused_summary', [
                '%count%' => $refused,
                '%total%' => \count($properties),
            ]));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * @return bool ob gelöscht werden durfte
     */
    private function report(SymfonyStyle $io, PruneResult $result): bool
    {
        $io->section($result->property->getName());

        $message = $this->translator->trans($result->note, [
            '%count%' => $result->reportedCount(),
            '%date%' => $result->cutoff?->format('d.m.Y') ?? '',
        ]);

        if (!$result->successful) {
            $io->warning($message);

            return false;
        }

        $io->text($message);

        return true;
    }
}
