<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Entity\ExportJob;
use App\Enum\ExportFormat;
use App\Repository\ExportJobRepository;
use App\ValueObject\ExportRequest;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Erzeugt die Datei eines Ausgabelaufs.
 *
 * Der Lauf schreibt im Strom. Die Zeilen kommen einzeln aus der Datenbank und gehen
 * einzeln in die Datei; zwei Jahre Messwerte laufen damit durch, ohne den Prozess zu
 * sprengen.
 *
 * Ein Fehlschlag bleibt sichtbar. Er wird am Lauf festgehalten und protokolliert, statt
 * eine Ausnahme in einen Arbeiter zu werfen, den niemand ansieht — sonst wartete jemand auf
 * eine Datei, die nie kommt.
 *
 * Die Datei liegt außerhalb des Webverzeichnisses. Ein Export nennt Räume, Verbräuche
 * und Beträge eines Haushalts.
 */
#[WithMonologChannel('export')]
final readonly class ExportRunner
{
    /**
     * @param iterable<ExportWriter> $writers
     */
    public function __construct(
        #[AutowireIterator('app.export_writer')]
        private iterable $writers,
        private ExportSource $source,
        private ExportJobRepository $jobs,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire('%app.export.directory%')]
        private string $directory,
    ) {
    }

    public function run(ExportJob $job): void
    {
        if (!$job->getState()->isReady()) {
            $job->started();
            $this->jobs->save($job);
        }

        try {
            $this->write($job);
        } catch (\Throwable $failure) {
            // Ohne den Pfad: Er gehört nicht in eine Meldung, die jemand am Bildschirm liest.
            $job->failed(str_replace($this->directory.'/', '', $failure->getMessage()), $this->clock->now());
            $this->jobs->save($job);

            $this->logger->error('Ausgabelauf {job} fehlgeschlagen: {reason}', [
                'job' => $job->getId(),
                'reason' => $failure->getMessage(),
            ]);
        }
    }

    /**
     * Der Pfad einer fertigen Datei — oder nichts, wenn es keine gibt.
     */
    public function pathOf(ExportJob $job): ?string
    {
        $name = $job->getFileName();

        if (null === $name || !$job->getState()->isReady()) {
            return null;
        }

        $path = $this->directory.'/'.$name;

        return is_file($path) ? $path : null;
    }

    /**
     * Entfernt die Datei eines Laufs. Ein Lauf ohne Datei ist kein Fehler.
     */
    public function discard(ExportJob $job): void
    {
        $path = $this->pathOf($job);

        if (null !== $path) {
            unlink($path);
        }
    }

    private function write(ExportJob $job): void
    {
        $request = ExportRequest::fromArray($job->getFilter());
        $writer = $this->writerFor($request->format);
        $moment = $this->clock->now();

        if (!is_dir($this->directory) && !mkdir($this->directory, 0o770, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Das Ausgabeverzeichnis ließ sich nicht anlegen.');
        }

        // Die Kennung im Namen: Zwei Läufe derselben Sekunde überschrieben sich sonst.
        $name = $job->getId().'-'.$request->fileName($moment);
        $path = $this->directory.'/'.$name;

        $rows = null;

        try {
            $rows = $writer->write($path, $this->source->header($request->subject), $this->source->rows($request));
        } finally {
            // Eine halbe Datei gehört zu keinem Lauf und bliebe sonst für immer liegen.
            if (null === $rows && is_file($path)) {
                unlink($path);
            }
        }

        $job->ready($name, $rows, (int) filesize($path), $this->clock->now());
        $this->jobs->save($job);

        $this->logger->info('Ausgabelauf {job} fertig: {rows} Zeilen.', ['job' => $job->getId(), 'rows' => $rows]);
    }

    private function writerFor(ExportFormat $format): ExportWriter
    {
        foreach ($this->writers as $writer) {
            if ($writer->supports($format)) {
                return $writer;
            }
        }

        // Ein Format ohne Schreiber ist ein Programmfehler und kein Betriebszustand.
        throw new \LogicException(\sprintf('Für "%s" gibt es keinen Schreiber.', $format->value));
    }
}
