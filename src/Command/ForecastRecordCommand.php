<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PropertyRepository;
use App\Service\DryRun;
use App\Service\ForecastDiary;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Schreibt die Hochrechnung der laufenden Perioden von Hand mit.
 *
 * Der tägliche Lauf macht dasselbe. Dieser Befehl ist der Weg, einen Prüfpunkt nachzuholen,
 * der übersprungen wurde, weil die Anwendung an dem Tag stand — solange der Punkt noch
 * nicht überschritten ist.
 */
#[AsCommand(name: 'app:forecast:record', description: 'Hält die Hochrechnung der laufenden Abrechnungsperioden fest.')]
final class ForecastRecordCommand
{
    public function __construct(
        private readonly DryRun $dryRun,
        private readonly PropertyRepository $properties,
        private readonly ForecastDiary $diary,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Nur zeigen, was geschähe — geschrieben wird nichts')]
        bool $dryRun = false,
    ): int {
        if (!$dryRun) {
            return $this->perform($io);
        }

        $io->note($this->translator->trans('console.forecast_record.dry_run'));

        return $this->dryRun->of(fn (): int => $this->perform($io));
    }

    private function perform(SymfonyStyle $io): int
    {
        $properties = $this->properties->findActive();

        if ([] === $properties) {
            $io->warning($this->translator->trans('console.forecast_record.no_property'));

            return Command::SUCCESS;
        }

        $written = 0;

        foreach ($properties as $property) {
            $count = $this->diary->record($property);
            $written += $count;

            $io->writeln($this->translator->trans('console.forecast_record.line', [
                '%property%' => $property->getName(),
                '%count%' => $count,
            ]));
        }

        $io->success($this->translator->trans('console.forecast_record.done', ['%count%' => $written]));

        return Command::SUCCESS;
    }
}
