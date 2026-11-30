<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Demo\DemoRemoval;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Entfernt den Demo-Bestand.
 *
 * Ohne Rückfrage, aber auch ohne Reichweite. Entfernt wird ausschließlich, was am
 * Demo-Objekt hängt; echte Daten bleiben unberührt. Für die vollständige Löschung gibt es
 * `app:purge` — und die fragt zweimal.
 */
#[AsCommand(name: 'app:demo:remove', description: 'Entfernt den Demo-Bestand. Echte Daten bleiben unberührt.')]
final class DemoRemoveCommand
{
    public function __construct(
        private readonly DemoRemoval $removal,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (!$this->removal->exists()) {
            $io->writeln($this->translator->trans('console.demo_remove.none'));

            return Command::SUCCESS;
        }

        $io->success($this->translator->trans('console.demo_remove.done', ['%count%' => $this->removal->remove()]));

        return Command::SUCCESS;
    }
}
