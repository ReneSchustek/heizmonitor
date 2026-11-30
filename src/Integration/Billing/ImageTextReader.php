<?php

declare(strict_types=1);

namespace App\Integration\Billing;

use App\Enum\DocumentTextOrigin;
use App\Port\DocumentTextSourceInterface;
use App\Port\Exception\DocumentWithoutTextException;
use App\Port\Exception\TimeoutException;
use App\Port\Exception\UnexpectedResponseException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Holt den Text aus einer Aufnahme — über eine Texterkennung auf derselben Maschine.
 *
 * Kein fremder Dienst. Eine Heizkostenabrechnung nennt Namen, Anschrift und Verbrauch
 * eines Haushalts; sie verlässt diese Maschine nicht. Die Erkennung läuft offline, liefert
 * bei gleicher Eingabe dasselbe Ergebnis und ist frei lizenziert.
 *
 * Die einzige Stelle, die das Werkzeug kennt. Ein Auswerter sieht Text und Seitenzahlen;
 * wechselt das Werkzeug, wechselt diese Klasse und sonst keine.
 *
 * Eine Aufnahme ist eine Seite. Mehr kann ein Bild nicht sein — anders als ein PDF, das
 * viele trägt. Wer eine Abrechnung abfotografiert, reicht deshalb mehrere Dateien ein, und
 * ihre Reihenfolge ist die Reihenfolge der Seiten.
 *
 * Das Original wird nicht angefasst. Die Erkennung liest die Datei und schreibt nichts
 * zurück; was sie zwischendurch braucht, entsteht daneben und verschwindet wieder.
 */
final readonly class ImageTextReader implements DocumentTextSourceInterface
{
    /** Das Werkzeug und die Sprache, in der eine deutsche Abrechnung geschrieben ist. */
    private const string PROGRAM = 'tesseract';
    private const string LANGUAGE = 'deu';

    /**
     * Die Seite als ein Block, nicht als selbst gefundene Blöcke.
     *
     * An einer abfotografierten Abrechnung gemessen: Die selbsttätige Blockerkennung
     * stolpert über Falz und Schatten und lässt ganze Absätze weg — bei der Probe die
     * Zeile mit dem Abrechnungszeitraum, also genau die, auf die es ankommt. Als ein Block
     * gelesen, steht sie da. Dazu landen Beschriftung und Betrag einer Tabellenzeile
     * nebeneinander, und das ist es, was ein zeilenweise suchender Auswerter braucht.
     */
    private const string SEGMENTATION = '6';

    /**
     * Die Anfänge der Bildformate, die eine Kamera oder ein Scanner liefert.
     *
     * Geprüft wird der Anfang der Datei und nicht ihre Endung: Wie eine Datei heißt, sagt
     * nichts darüber, was in ihr steht.
     *
     * @var array<string, string>
     */
    private const array MAGIC = [
        'jpeg' => "\xFF\xD8\xFF",
        'png' => "\x89PNG\r\n\x1A\n",
        'tiff-le' => "II\x2A\x00",
        'tiff-be' => "MM\x00\x2A",
    ];

    public function __construct(
        #[Autowire('%app.billing_document.max_image_bytes%')]
        private int $maxBytes,
    ) {
    }

    public function supports(string $path): bool
    {
        $head = $this->headOf($path);

        if ('' === $head) {
            return false;
        }

        foreach (self::MAGIC as $magic) {
            if (str_starts_with($head, $magic)) {
                return true;
            }
        }

        return false;
    }

    public function origin(): DocumentTextOrigin
    {
        return DocumentTextOrigin::Recognised;
    }

    /**
     * Der erkannte Text der Aufnahme — eine Seite, also eine Zeichenkette.
     *
     * @return list<string>
     *
     * @throws UnexpectedResponseException  wenn die Datei fehlt, zu groß ist oder das
     *                                      Werkzeug fehlschlägt
     * @throws DocumentWithoutTextException wenn die Erkennung kein Zeichen findet
     * @throws TimeoutException             wenn die Erkennung länger dauert als erlaubt
     */
    public function pages(string $path, int $timeout): array
    {
        $this->assertReadable($path);

        // `stdout` als Ziel: Ohne Ausgabedatei entsteht neben dem Original nichts, das
        // jemand wegräumen müsste — und nichts, das liegenbleibt, wenn der Lauf abbricht.
        $process = new Process([self::PROGRAM, $path, 'stdout', '-l', self::LANGUAGE, '--psm', self::SEGMENTATION]);
        $process->setTimeout((float) $timeout);

        try {
            $process->run();
        } catch (ProcessTimedOutException $error) {
            throw new TimeoutException('Die Texterkennung hat zu lange gedauert.', ['seconds' => $timeout], $error);
        }

        if (!$process->isSuccessful()) {
            // Ohne den Pfad: In ihm steht der Ablageort des Archivs. Die Ausgabe des Werkzeugs
            // wird auf 200 Zeichen gekürzt, weil sie beliebig lang sein kann.
            throw new UnexpectedResponseException('Die Texterkennung ist fehlgeschlagen.', ['error' => mb_substr(trim($process->getErrorOutput()), 0, 200)]);
        }

        $text = trim($process->getOutput());

        if ('' === $text) {
            throw new DocumentWithoutTextException('Auf der Aufnahme ist kein Text zu erkennen.', ['bytes' => $this->sizeOf($path)]);
        }

        return [$text];
    }

    /**
     * Ob das Werkzeug überhaupt vorliegt — für die Betriebsseite.
     *
     * Eine Anwendung, die Bilder annimmt und sie erst beim Lesen nicht verarbeiten kann,
     * meldet den Fehler dem Falschen: Der Benutzer hat alles richtig gemacht.
     */
    public function isAvailable(): bool
    {
        $process = new Process([self::PROGRAM, '--version']);
        // Die Versionsabfrage antwortet sofort; zehn Sekunden fangen nur ein hängendes Werkzeug ab.
        $process->setTimeout(10.0);
        $process->run();

        return $process->isSuccessful();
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
            throw new UnexpectedResponseException('Die Aufnahme ist größer als erlaubt.', ['bytes' => $bytes, 'limit' => $this->maxBytes]);
        }
    }

    private function headOf(string $path): string
    {
        $handle = @fopen($path, 'rb');

        if (false === $handle) {
            return '';
        }

        // Acht Byte: so lang ist die längste Kennung, die des PNG.
        $head = fread($handle, 8);
        fclose($handle);

        return false === $head ? '' : $head;
    }

    private function sizeOf(string $path): int
    {
        $bytes = filesize($path);

        return false === $bytes ? 0 : $bytes;
    }
}
