<?php

declare(strict_types=1);

namespace App\Integration\Billing;

use App\Enum\DocumentTextOrigin;
use App\Port\DocumentTextSourceInterface;
use App\Port\Exception\DocumentWithoutTextException;
use App\Port\Exception\TimeoutException;
use App\Port\Exception\UnexpectedResponseException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Holt den Text aus einer PDF-Datei — Seite für Seite.
 *
 * Die einzige Stelle, die die Lesebibliothek kennt. Ein Auswerter sieht Text und
 * Seitenzahlen; wechselt die Bibliothek, wechselt diese Klasse und sonst keine.
 *
 * Gelesen wird, nicht ausgeführt. Die Bibliothek entpackt Inhaltsströme und deutet
 * Schriftkodierungen; eingebettetes JavaScript, Formularaktionen und Startbefehle eines
 * Dokuments werden dabei nicht angefasst. Verschlüsselte Dateien werden abgewiesen statt
 * aufgebrochen.
 *
 * Drei Grenzen: Dateigröße (vor dem Öffnen), Seitenzahl (vor dem Auslesen des Textes) und
 * Zeit (zwischen den Seiten). Ein Dokument mit zehntausend Seiten würde den Arbeiter sonst
 * so lange binden, bis ihn jemand abschießt, und ein absichtlich aufgeblähtes erst recht.
 *
 * Ein Dokument ohne einen einzigen Buchstaben wird abgewiesen. Ein eingescanntes Blatt
 * ist ein Bild in einem gültigen PDF: Es öffnet sich, es hat Seiten, und keine trägt ein
 * Zeichen. Ohne diesen Abbruch reichte der Reader eine Handvoll leerer Zeichenketten weiter,
 * und jeder Auswerter sagte der Reihe nach „nicht meins" — der Benutzer suchte den Fehler
 * dann beim Abrechner statt beim Scanner.
 *
 * Zuständigkeit und Lesen sind getrennt. `supports()` sieht nur den Dateianfang; gelesen
 * wird erst in `pages()`, und `DocumentText` ruft das je Datei einmal auf. Das Dokument
 * wird dadurch nicht zweimal entpackt, ohne dass diese Klasse sich etwas merkt.
 */
final readonly class PdfTextReader implements DocumentTextSourceInterface
{
    /** Die ersten fünf Zeichen jeder PDF-Datei. */
    private const string MAGIC = '%PDF-';

    public function __construct(
        private ClockInterface $clock,
        #[Autowire('%app.billing_document.max_bytes%')]
        private int $maxBytes,
        #[Autowire('%app.billing_document.max_pages%')]
        private int $maxPages,
    ) {
    }

    /**
     * Der Text der Datei, eine Zeichenkette je Seite — Seite 1 an Position 0.
     *
     * @return list<string>
     *
     * @throws UnexpectedResponseException    wenn die Datei fehlt, zu groß ist, zu viele
     *                                        Seiten hat oder sich nicht lesen lässt
     * @throws DocumentWithoutTextException   wenn keine Seite Text trägt
     * @throws TimeoutException               wenn das Lesen länger dauert als erlaubt
     */
    public function pages(string $path, int $timeout): array
    {
        $this->assertReadable($path);

        $deadline = $this->clock->now()->modify(\sprintf('+%d seconds', $timeout));

        try {
            $document = $this->parser()->parseFile($path);
            $pages = $document->getPages();
        } catch (\Throwable $error) {
            throw new UnexpectedResponseException('Die Datei ließ sich nicht als PDF lesen.', ['bytes' => $this->sizeOf($path)], $error);
        }

        if (\count($pages) > $this->maxPages) {
            throw new UnexpectedResponseException('Das Dokument hat mehr Seiten als erlaubt.', ['pages' => \count($pages), 'limit' => $this->maxPages]);
        }

        $texts = [];

        foreach ($pages as $page) {
            if ($this->clock->now() > $deadline) {
                throw new TimeoutException('Das Lesen des Dokuments hat zu lange gedauert.', ['seconds' => $timeout, 'pages_read' => \count($texts)]);
            }

            $texts[] = $page->getText();
        }

        $this->assertAnyText($texts, $path);

        return $texts;
    }

    /**
     * Ob die Datei ein PDF ist — an ihrem Anfang und nicht an ihrer Endung.
     */
    public function supports(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if (false === $handle) {
            return false;
        }

        $head = fread($handle, \strlen(self::MAGIC));
        fclose($handle);

        return self::MAGIC === $head;
    }

    public function origin(): DocumentTextOrigin
    {
        return DocumentTextOrigin::Read;
    }

    /**
     * Eine einzelne leere Seite bleibt eine leere Seite — ein Deckblatt oder eine
     * Rückseite ist normal. Erst wenn keine Seite ein Zeichen trägt, ist es ein Scan.
     *
     * @param list<string> $texts
     *
     * @throws DocumentWithoutTextException
     */
    private function assertAnyText(array $texts, string $path): void
    {
        foreach ($texts as $text) {
            if ('' !== trim($text)) {
                return;
            }
        }

        throw new DocumentWithoutTextException('Das Dokument enthält keinen Text.', ['pages' => \count($texts), 'bytes' => $this->sizeOf($path)]);
    }

    /**
     * @throws UnexpectedResponseException
     */
    private function assertReadable(string $path): void
    {
        if (!is_file($path)) {
            throw new UnexpectedResponseException('Die Datei liegt nicht vor.', ['path' => basename($path)]);
        }

        $bytes = $this->sizeOf($path);

        if ($bytes > $this->maxBytes) {
            throw new UnexpectedResponseException('Die Datei ist größer als erlaubt.', ['bytes' => $bytes, 'limit' => $this->maxBytes]);
        }
    }

    private function parser(): Parser
    {
        $config = new Config();
        // Bilder werden nicht gebraucht und sind der größte Teil einer Abrechnung. Sie im
        // Speicher zu halten, kostet ein Vielfaches des Textes, um den es geht.
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit($this->maxBytes);
        // Eine verschlüsselte Datei wird abgewiesen und nicht aufgebrochen: Wer sie schützt,
        // hat einen Grund, und ein Umgehen stünde nirgends geschrieben.
        $config->setIgnoreEncryption(false);

        return new Parser([], $config);
    }

    private function sizeOf(string $path): int
    {
        $bytes = filesize($path);

        return false === $bytes ? 0 : $bytes;
    }
}
