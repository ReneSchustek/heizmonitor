<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PropertyRepository;
use App\Service\AutomationRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Wertet die Automationen von Hand aus.
 *
 * Gedacht für die Fehlersuche: Wer wissen will, warum eine Automation nicht schaltet, sieht
 * hier zu, statt auf den nächsten Takt zu warten. Was dabei geschieht, geschieht wirklich —
 * für den Blick ohne Eingriff gibt es den Probelauf in der Oberfläche.
 */
#[AsCommand(name: 'app:automation:run', description: 'Wertet die Automationen aus.')]
final class AutomationRunCommand
{
    public function __construct(
        private readonly PropertyRepository $properties,
        private readonly AutomationRunner $runner,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $properties = $this->properties->findActive();

        if ([] === $properties) {
            $io->warning($this->translator->trans('console.automation_run.no_property'));

            return Command::SUCCESS;
        }

        $executed = 0;

        foreach ($properties as $property) {
            $count = $this->runner->run($property);
            $executed += $count;

            $io->writeln($this->translator->trans('console.automation_run.line', [
                '%property%' => $property->getName(),
                '%count%' => $count,
            ]));
        }

        $io->success($this->translator->trans('console.automation_run.done', ['%count%' => $executed]));

        return Command::SUCCESS;
    }
}
