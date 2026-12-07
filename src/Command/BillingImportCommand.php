<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\BillingDocument;
use App\Entity\Unit;
use App\Repository\UnitRepository;
use App\Service\BillingDocumentAdoption;
use App\Service\BillingDocumentReview;
use App\Service\BillingImportService;
use App\Service\DryRun;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Liest eine Heizkostenabrechnung von der Konsole ein.
 *
 * Derselbe Weg wie über die Oberfläche. Archiviert, ausgewertet, geprüft — ein zweiter
 * Weg mit eigener Auswertung liefe irgendwann anders als der erste.
 *
 * Übernommen wird nur auf Verlangen. Der Befehl liest und zeigt; was daraus Posten und
 * Ablesungen werden, entscheidet `--adopt`. Ein Import, der stillschweigend übernimmt, lässt
 * sich später nicht mehr auseinandersortieren.
 */
#[AsCommand(name: 'app:billing:import', description: 'Liest eine Heizkostenabrechnung ein und zeigt, was gefunden wurde.')]
final class BillingImportCommand
{
    public function __construct(
        private readonly BillingImportService $import,
        private readonly BillingDocumentReview $review,
        private readonly BillingDocumentAdoption $adoption,
        private readonly UnitRepository $units,
        private readonly TranslatorInterface $translator,
        private readonly DryRun $dryRun,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Die Datei — PDF oder CSV')]
        string $file,
        #[Argument(description: 'Kennung der Einheit, zu der die Abrechnung gehört')]
        int $unit,
        #[Option(description: 'Die gefundenen Werte gleich übernehmen')]
        bool $adopt = false,
        #[Option(description: 'Nur zeigen, was geschähe — geschrieben wird nichts')]
        bool $dryRun = false,
    ): int {
        if (!is_file($file)) {
            $io->error($this->translator->trans('console.billing_import.no_file'));

            return Command::FAILURE;
        }

        $found = $this->units->find($unit);

        if (!$found instanceof Unit) {
            $io->error($this->translator->trans('console.billing_import.no_unit'));

            return Command::FAILURE;
        }

        if (!$dryRun) {
            return $this->perform($io, $file, $found, $adopt);
        }

        $io->note($this->translator->trans('console.billing_import.dry_run'));

        return $this->dryRun->of(fn (): int => $this->perform($io, $file, $found, $adopt));
    }

    private function perform(SymfonyStyle $io, string $file, Unit $unit, bool $adopt): int
    {
        // Die Datei kommt sonst aus einem Formular; von der Konsole steht sie schon da,
        // wo sie hingehört — geprüft wird sie gleich streng.
        $outcome = $this->import->import([new UploadedFile($file, basename($file), null, null, true)], $unit, null, null);

        if ($outcome->isRefused()) {
            $io->error($this->translator->trans((string) $outcome->refusal, $outcome->parameters));

            return Command::FAILURE;
        }

        $document = $outcome->document;

        if (null === $document) {
            $io->error($this->translator->trans('console.billing_import.no_storage'));

            return Command::FAILURE;
        }

        $summary = $this->review->summaryOf($document);
        $io->definitionList(
            [$this->translator->trans('console.billing_import.file') => $document->getOriginalName()],
            [$this->translator->trans('console.billing_import.found') => (string) $summary->total()],
            [$this->translator->trans('console.billing_import.missing') => (string) \count($summary->missing)],
        );

        return $adopt ? $this->adopt($io, $document) : Command::SUCCESS;
    }

    private function adopt(SymfonyStyle $io, BillingDocument $document): int
    {
        $refusal = $this->adoption->refusalFor($document);

        if (null !== $refusal) {
            $io->error($this->translator->trans($refusal));

            return Command::FAILURE;
        }

        $report = $this->adoption->adopt($document, null);
        $io->success($this->translator->trans('console.billing_import.done', [
            '%costs%' => $report->costsCreated,
            '%readings%' => $report->readingsCreated,
        ]));

        return Command::SUCCESS;
    }
}
