<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentPage;
use App\Entity\Unit;
use App\Repository\BillingDocumentRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Das Archiv der hochgeladenen Abrechnungen.
 *
 * Der Dateiname des Absenders wird verworfen. Er ist eine Angabe von außen und taugt
 * deshalb nicht als Pfad — `../../config/packages/security.yaml` ist ein gültiger
 * Dateiname. Vergeben wird ein neuer, zufälliger; der alte bleibt als Anzeige stehen.
 *
 * Geprüft wird der Inhalt, nicht die Endung. Eine Datei heißt `abrechnung.pdf`, weil
 * jemand sie so genannt hat. Ob ein PDF oder eine Aufnahme darin steht, sagt allein ihr
 * Anfang — und wer das lesen kann, sind die Textquellen.
 *
 * Ein Beleg kann aus mehreren Dateien bestehen. Wer seine Abrechnung abfotografiert,
 * reicht eine Datei je Seite ein; ihre Reihenfolge ist die Reihenfolge ihrer Namen. Die
 * Prüfsumme steht über allen zusammen: Dieselbe Abrechnung zweimal einzureichen ergäbe
 * zwei Sätze erkannter Werte über denselben Sachverhalt.
 *
 * Das Archiv liegt außerhalb des Web-Wurzelverzeichnisses. Eine Abrechnung nennt Namen,
 * Anschrift und Verbrauch eines Haushalts; sie darf nicht dadurch erreichbar sein, dass
 * jemand den Pfad errät.
 */
final readonly class BillingDocumentStore
{
    public function __construct(
        private BillingDocumentRepository $documents,
        private DocumentText $text,
        private ClockInterface $clock,
        #[Autowire('%app.billing_document.directory%')]
        private string $directory,
        #[Autowire('%app.billing_document.max_bytes%')]
        private int $maxBytes,
        #[Autowire('%app.billing_document.max_image_bytes%')]
        private int $maxImageBytes,
        #[Autowire('%app.billing_document.max_pages%')]
        private int $maxPages,
    ) {
    }

    /**
     * Ob diese Dateien als ein Beleg ins Archiv dürfen.
     *
     * @param list<UploadedFile> $files
     *
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn nichts dagegen spricht
     */
    public function refusalFor(array $files, Unit $unit): ?string
    {
        if ([] === $files) {
            return 'billing.document.refused.upload';
        }

        // Eine Aufnahme ist eine Seite: Mehr Dateien als Seiten erlaubt sind, ergäben einen
        // Beleg, den kein Auswerter zu Ende liest.
        if (\count($files) > $this->maxPages) {
            return 'billing.document.refused.pages';
        }

        foreach ($files as $file) {
            $refusal = $this->refusalForFile($file);

            if (null !== $refusal) {
                return $refusal;
            }
        }

        return null === $this->documents->findByChecksum($unit, $this->checksumOf($files))
            ? null
            : 'billing.document.refused.duplicate';
    }

    /**
     * Legt die Dateien ins Archiv und beschreibt den Beleg — gespeichert wird der Datensatz
     * noch nicht.
     *
     * Erst wenn die Auswertung durch ist, steht fest, ob aus dem Beleg etwas wird. Ein
     * vorher gespeicherter Datensatz bliebe bei einer Abweisung als halber Vorgang liegen.
     *
     * @param list<UploadedFile> $files in der Reihenfolge ihrer Seiten
     *
     * @throws FileException wenn sich eine Datei nicht ablegen lässt
     */
    public function archive(array $files, Unit $unit): BillingDocument
    {
        $document = new BillingDocument(
            $unit,
            $this->nameOf($files),
            $this->checksumOf($files),
            array_sum(array_map($this->sizeOf(...), $files)),
            $this->clock->now(),
        );

        $position = 0;

        foreach ($files as $file) {
            $originalName = $file->getClientOriginalName();
            $storedName = bin2hex(random_bytes(16));
            $bytes = $this->sizeOf($file);

            $moved = false;

            try {
                $file->move($this->directory, $storedName);
                $moved = true;
            } finally {
                // Die schon abgelegten Seiten gehören zu keinem Beleg.
                if (!$moved) {
                    $this->discard($document);
                }
            }

            $document->addPage(new BillingDocumentPage(
                $document,
                ++$position,
                '' === $originalName ? $storedName : $originalName,
                $storedName,
                $bytes,
            ));
        }

        return $document;
    }

    /**
     * Wo eine einzelne Datei des Belegs liegt.
     */
    public function pathOf(BillingDocumentPage $page): string
    {
        return $this->directory.\DIRECTORY_SEPARATOR.$page->getStoredName();
    }

    /**
     * Wo die Dateien des Belegs liegen, in der Reihenfolge ihrer Seiten.
     *
     * @return list<string>
     */
    public function pathsOf(BillingDocument $document): array
    {
        return array_map($this->pathOf(...), $document->getPages());
    }

    /**
     * Ob jede Datei des Belegs noch da ist. Ein Beleg mit fehlendem Original ist keiner.
     */
    public function has(BillingDocument $document): bool
    {
        foreach ($this->pathsOf($document) as $path) {
            if (!is_file($path)) {
                return false;
            }
        }

        return [] !== $document->getPages();
    }

    /**
     * Löscht die Dateien eines Belegs.
     *
     * Gerufen wird es für abgewiesene Uploads, die nie ein Beleg wurden, und für einen
     * Beleg, den jemand entfernt. Ein übernommener Beleg bleibt, er ist der Beleg, auf den
     * sich jede Zahl beruft; das entscheidet der Aufrufer, hier wird nicht geprüft.
     */
    public function discard(BillingDocument $document): void
    {
        foreach ($this->pathsOf($document) as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Der Name des Belegs für die Anzeige: der der einzigen Datei, sonst der der ersten.
     *
     * @param list<UploadedFile> $files
     */
    private function nameOf(array $files): string
    {
        $first = $files[0]->getClientOriginalName();

        return '' === $first ? 'Beleg' : $first;
    }

    private function refusalForFile(UploadedFile $file): ?string
    {
        if (!$file->isValid()) {
            return 'billing.document.refused.upload';
        }

        $origin = $this->text->originOf($file->getPathname());

        // Was keine Textquelle lesen kann, ist für diese Anwendung keine Abrechnung.
        if (null === $origin) {
            return 'billing.document.refused.type';
        }

        $limit = $origin->needsMarking() ? $this->maxImageBytes : $this->maxBytes;

        return $this->sizeOf($file) > $limit ? 'billing.document.refused.size' : null;
    }

    private function sizeOf(UploadedFile $file): int
    {
        $bytes = $file->getSize();

        return false === $bytes ? 0 : $bytes;
    }

    /**
     * Die Prüfsumme über alle Dateien in ihrer Reihenfolge.
     *
     * Über alle und nicht je Datei. Dieselbe Aufnahme kann in zwei verschiedenen Belegen
     * vorkommen — etwa, wenn jemand eine vergessene Seite nachreicht und alles noch einmal
     * einreicht. Verglichen wird deshalb der Beleg, nicht sein Blatt.
     *
     * @param list<UploadedFile> $files
     */
    private function checksumOf(array $files): string
    {
        $context = hash_init('sha256');

        foreach ($files as $file) {
            hash_update($context, (string) hash_file('sha256', $file->getPathname()));
        }

        return hash_final($context);
    }
}
