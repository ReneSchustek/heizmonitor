<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PropertyRepository;
use App\Service\AnomalyScan;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Prüft von Hand auf Auffälligkeiten.
 *
 * Der häufige Lauf prüft, was sich in Minuten ändern kann, der nächtliche alles. Nach dem
 * Übernehmen einer Abrechnung stößt dieser Befehl den vollständigen Lauf von Hand an.
 */
#[AsCommand(name: 'app:anomaly:scan', description: 'Prüft die Objekte auf Auffälligkeiten.')]
final class AnomalyScanCommand
{
    public function __construct(
        private readonly PropertyRepository $properties,
        private readonly AnomalyScan $scan,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Nur die Arten, die minütlich geprüft werden')]
        bool $live = false,
    ): int {
        $properties = $this->properties->findActive();

        if ([] === $properties) {
            $io->warning($this->translator->trans('console.anomaly_scan.no_property'));

            return Command::SUCCESS;
        }

        $created = 0;

        foreach ($properties as $property) {
            $count = $this->scan->run($property, $live);
            $created += $count;

            $io->writeln($this->translator->trans('console.anomaly_scan.line', [
                '%property%' => $property->getName(),
                '%count%' => $count,
            ]));
        }

        $io->success($this->translator->trans('console.anomaly_scan.done', ['%count%' => $created]));

        return Command::SUCCESS;
    }
}
