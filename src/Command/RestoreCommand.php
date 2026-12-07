<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Backup\BackupSeal;
use App\Service\Backup\RestoreService;
use App\ValueObject\BackupManifest;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Spielt eine Sicherung ein — nach Prüfung, Vorschau und Bestätigung.
 *
 * Ohne Bestätigung geschieht nichts. Eine Wiederherstellung überschreibt alles; sie ist
 * kein Befehl, den man im Vorbeigehen tippt.
 *
 * Eine verschlossene Sicherung wird hier geöffnet und nirgends sonst. Der geheime
 * Schlüssel kommt als Datei mit; die geöffnete Fassung liegt nur so lange, wie das
 * Einspielen dauert.
 */
#[AsCommand(name: 'app:restore', description: 'Spielt eine Sicherung ein — mit Prüfung, Vorschau und Bestätigung.')]
final class RestoreCommand
{
    public function __construct(
        private readonly RestoreService $restore,
        private readonly BackupSeal $seal,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Die Sicherungsdatei')]
        string $file,
        #[Option(description: 'Ohne Rückfrage einspielen')]
        bool $confirm = false,
        #[Option(description: 'Die Datei mit dem geheimen Schlüssel — für eine verschlossene Sicherung')]
        ?string $key = null,
    ): int {
        if (!is_file($file)) {
            $io->error($this->translator->trans('console.restore.no_file'));

            return Command::FAILURE;
        }

        try {
            $opened = $this->opened($file, $key);
        } catch (\RuntimeException $failure) {
            $io->error($failure->getMessage());

            return Command::FAILURE;
        }

        try {
            return $this->play($io, $opened, $confirm);
        } finally {
            // Die geöffnete Kopie enthält alle Daten unverschlossen und bleibt nicht liegen.
            if ($opened !== $file) {
                unlink($opened);
            }
        }
    }

    /**
     * Der Weg von der Prüfung bis zum Einspielen.
     */
    private function play(SymfonyStyle $io, string $file, bool $confirm): int
    {
        $preview = $this->restore->inspect($file);

        if (!$preview->isPossible()) {
            $io->error($this->translator->trans('console.restore.refused', [
                '%reason%' => $this->translator->trans((string) $preview->refusal),
            ]));

            return Command::FAILURE;
        }

        $this->show($io, $preview->manifest, $preview->rows());

        if (!$confirm && !$io->confirm($this->translator->trans('console.restore.confirm'), false)) {
            $io->writeln($this->translator->trans('console.restore.cancelled'));

            return Command::SUCCESS;
        }

        $counts = $this->restore->restore($file);
        $io->success($this->translator->trans('console.restore.done', [
            '%rows%' => array_sum($counts),
            '%tables%' => \count($counts),
        ]));

        if (null !== $preview->manifest && $this->restore->needsMigration($preview->manifest)) {
            $io->warning($this->translator->trans('console.restore.migrate'));
        }

        return Command::SUCCESS;
    }

    /**
     * Die offene Fassung der Sicherung — die Datei selbst oder eine geöffnete Kopie.
     */
    private function opened(string $file, ?string $key): string
    {
        if (!BackupSeal::isSealed($file)) {
            return $file;
        }

        if (null === $key) {
            throw new \RuntimeException('Diese Sicherung ist verschlossen. Der geheime Schlüssel gehört über --key dazu.');
        }

        $target = tempnam(sys_get_temp_dir(), 'heizmonitor-');

        if (false === $target) {
            throw new \RuntimeException('Für die geöffnete Sicherung ließ sich keine Datei anlegen.');
        }

        $opened = false;

        try {
            $path = $this->seal->open($file, $key, $target);
            $opened = true;

            return $path;
        } finally {
            // Was bis zum Abbruch geschrieben wurde, steht unverschlossen in dieser Datei.
            if (!$opened) {
                unlink($target);
            }
        }
    }

    /**
     * @param list<array{table: string, current: int, restored: int}> $rows
     */
    private function show(SymfonyStyle $io, ?BackupManifest $manifest, array $rows): void
    {
        if (!$manifest instanceof BackupManifest) {
            return;
        }

        $io->section($this->translator->trans('console.restore.section'));
        $io->definitionList(
            [$this->translator->trans('console.restore.created') => $manifest->createdAt->format('Y-m-d H:i')],
            [$this->translator->trans('console.restore.scope') => $manifest->scope],
            [$this->translator->trans('console.restore.version') => $manifest->version],
            [$this->translator->trans('console.restore.schema') => $manifest->schema()],
            [$this->translator->trans('console.restore.documents') => (string) $manifest->documents],
        );

        $io->note($manifest->note);
        $io->table(
            array_map($this->translator->trans(...), [
                'console.restore.column.table',
                'console.restore.column.now',
                'console.restore.column.after',
            ]),
            array_map(static fn (array $row): array => [$row['table'], (string) $row['current'], (string) $row['restored']], $rows),
        );
    }
}
