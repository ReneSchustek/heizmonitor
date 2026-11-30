<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Backup\BackupSeal;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Erzeugt das Schlüsselpaar, mit dem Sicherungen verschlossen werden.
 *
 * Der geheime Teil geht in eine Datei, nicht auf den Bildschirm. Was im Terminal steht,
 * steht auch im Verlauf der Sitzung; ein Schlüssel hat dort nichts verloren.
 *
 * Und diese Datei gehört anschließend woandershin. Liegt sie neben den Sicherungen, ist
 * das Verschließen nur noch Zierrat.
 */
#[AsCommand(name: 'app:backup:key', description: 'Erzeugt ein Schlüsselpaar zum Verschließen der Sicherungen.')]
final class BackupKeyCommand
{
    public function __construct(
        private readonly BackupSeal $seal,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Wohin der geheime Teil geschrieben wird')]
        string $file,
    ): int {
        if (is_file($file)) {
            $io->error($this->translator->trans('console.backup_key.exists'));

            return Command::FAILURE;
        }

        $public = $this->seal->createKeyPair($file);

        $io->success($this->translator->trans('console.backup_key.done', ['%file%' => $file]));
        $io->writeln($this->translator->trans('console.backup_key.public_part'));
        $io->writeln('');
        $io->writeln('    BACKUP_PUBLIC_KEY='.$public);

        return Command::SUCCESS;
    }
}
