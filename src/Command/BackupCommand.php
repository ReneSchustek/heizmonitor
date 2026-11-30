<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\BackupScope;
use App\Service\Backup\BackupService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Legt eine Sicherung an.
 *
 * Ohne Messwerte ist der Umfang für die Sicherung vor einem Deployment. Zwölf Millionen
 * Messwerte im Jahr machen daraus sonst eine Sache von Minuten.
 */
#[AsCommand(name: 'app:backup', description: 'Legt eine Sicherung aus Datenbank, Einstellungen und Abrechnungen an.')]
final class BackupCommand
{
    public function __construct(
        private readonly BackupService $backups,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Ohne die Messreihe sichern — schnell, für den Stand vor einem Deployment')]
        bool $withoutMeasurements = false,
    ): int {
        $scope = $withoutMeasurements ? BackupScope::WithoutMeasurements : BackupScope::Full;

        try {
            $path = $this->backups->create($scope);
        } catch (\RuntimeException $failure) {
            $io->error($failure->getMessage());

            return Command::FAILURE;
        }

        $io->success($this->translator->trans('console.backup.done', [
            '%file%' => basename($path),
            '%scope%' => $scope->value,
        ]));

        return Command::SUCCESS;
    }
}
