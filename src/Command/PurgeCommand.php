<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PropertyRepository;
use App\Service\Backup\PurgeService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Löscht alle Fachdaten.
 *
 * Zwei Bestätigungen, und die zweite ist der Name des Objekts. Ein „ja" tippt man aus
 * Versehen; einen Namen abzuschreiben, während daneben steht, was verloren geht, tut man
 * nicht nebenbei.
 *
 * Konten und Änderungsprotokoll bleiben. Ohne Konto käme niemand mehr hinein, und gerade
 * der Eintrag über diese Löschung muss nachlesbar bleiben.
 */
#[AsCommand(name: 'app:purge', description: 'Löscht alle Fachdaten. Konten und Änderungsprotokoll bleiben.')]
final class PurgeCommand
{
    public function __construct(
        private readonly PurgeService $purge,
        private readonly PropertyRepository $properties,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Die erste Bestätigung. Ohne sie geschieht nichts.')]
        bool $confirm = false,
    ): int {
        $counts = $this->purge->preview();
        $io->table(array_map($this->translator->trans(...), [
            'console.purge.column.table',
            'console.purge.column.rows',
        ]), array_map(
            static fn (string $table, int $rows): array => [$table, (string) $rows],
            array_keys($counts),
            array_values($counts),
        ));

        if (!$confirm) {
            $io->warning($this->translator->trans('console.purge.needs_confirm'));

            return Command::SUCCESS;
        }

        // Die zweite Bestätigung: der Name des Objekts. Ohne Objekt gibt es nichts
        // abzuschreiben — dann genügt die erste.
        $properties = $this->properties->findAllOrdered();
        $expected = [] === $properties ? null : $properties[0]->getName();

        if (null !== $expected && $io->ask($this->translator->trans('console.purge.confirm')) !== $expected) {
            $io->error($this->translator->trans('console.purge.name_wrong'));

            return Command::FAILURE;
        }

        $removed = $this->purge->purge();
        $io->success($this->translator->trans('console.purge.done', [
            '%rows%' => array_sum($removed),
            '%tables%' => \count($removed),
        ]));

        return Command::SUCCESS;
    }
}
