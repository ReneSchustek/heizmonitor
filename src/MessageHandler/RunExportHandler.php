<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\ExportJob;
use App\Message\RunExport;
use App\Repository\ExportJobRepository;
use App\Service\Export\ExportRunner;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Erzeugt die Datei eines Ausgabelaufs.
 *
 * Ein Lauf, den es nicht mehr gibt, ist kein Fehler. Wer ihn entfernt hat, während er in
 * der Schlange stand, hat das gewollt.
 */
#[AsMessageHandler]
final readonly class RunExportHandler
{
    public function __construct(
        private ExportJobRepository $jobs,
        private ExportRunner $runner,
    ) {
    }

    public function __invoke(RunExport $message): void
    {
        $job = $this->jobs->find($message->job);

        if ($job instanceof ExportJob) {
            $this->runner->run($job);
        }
    }
}
