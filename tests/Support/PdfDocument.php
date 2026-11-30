<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Baut eine PDF-Datei aus Textzeilen — für Prüfungen des Auswerters.
 *
 * Die Prüfgrundlage entsteht hier und kommt nicht aus einem Archiv. Eine echte
 * Heizkostenabrechnung nennt Namen, Anschrift und Kundennummer; sie gehört in kein
 * Repository. Was der Auswerter können muss, lässt sich an nachgebauten Auszügen zeigen —
 * und die lassen sich zudem gezielt verändern, um einen weiteren Jahrgang nachzustellen.
 *
 * Erzeugt wird das Einfachste, was ein Leseprogramm annimmt: unkomprimierte
 * Inhaltsströme, eine Standardschrift, eine gültige Verweistabelle. Nichts davon ist
 * hübsch, aber alles davon ist lesbar.
 */
final class PdfDocument
{
    /** Der Zeichensatz, den `WinAnsiEncoding` erwartet. */
    private const string ENCODING = 'CP1252';

    /**
     * Schreibt eine PDF-Datei mit einer Seite je Eintrag.
     *
     * @param list<list<string>> $pages je Seite ihre Zeilen
     */
    public static function write(string $path, array $pages): void
    {
        file_put_contents($path, self::build($pages));
    }

    /**
     * @param list<list<string>> $pages
     */
    public static function build(array $pages): string
    {
        $count = \count($pages);
        $fontId = 3 + 2 * $count;

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => \sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', self::kids($count), $count),
            $fontId => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];

        foreach ($pages as $index => $lines) {
            $pageId = 3 + 2 * $index;
            $contentId = $pageId + 1;
            $stream = self::streamFor($lines);

            // Das Seitenmaß 595 mal 842 ist DIN A4 in PDF-Punkten.
            $objects[$pageId] = \sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
                .'/Resources << /Font << /F1 %d 0 R >> >> /Contents %d 0 R >>',
                $fontId,
                $contentId,
            );
            $objects[$contentId] = \sprintf("<< /Length %d >>\nstream\n%s\nendstream", \strlen($stream), $stream);
        }

        ksort($objects);

        return self::assemble($objects, $fontId + 1);
    }

    /**
     * @param list<string> $lines
     */
    private static function streamFor(array $lines): string
    {
        $body = "BT\n/F1 10 Tf\n40 800 Td\n14 TL\n";

        foreach ($lines as $line) {
            $body .= \sprintf("(%s) Tj\nT*\n", self::escape($line));
        }

        return $body.'ET';
    }

    private static function escape(string $line): string
    {
        $encoded = iconv('UTF-8', self::ENCODING.'//TRANSLIT', $line);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], false === $encoded ? $line : $encoded);
    }

    private static function kids(int $count): string
    {
        $kids = [];

        for ($index = 0; $index < $count; ++$index) {
            $kids[] = \sprintf('%d 0 R', 3 + 2 * $index);
        }

        return implode(' ', $kids);
    }

    /**
     * Setzt die Objekte zusammen und führt dabei Buch über ihre Anfänge — die
     * Verweistabelle braucht die Byteversätze auf zehn Stellen genau.
     *
     * @param array<int, string> $objects
     * @param int                $size    eine Nummer über der höchsten vergebenen
     */
    private static function assemble(array $objects, int $size): string
    {
        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = \strlen($pdf);
            $pdf .= \sprintf("%d 0 obj\n%s\nendobj\n", $id, $body);
        }

        $start = \strlen($pdf);

        $pdf .= \sprintf("xref\n0 %d\n0000000000 65535 f \n", $size);

        for ($id = 1; $id < $size; ++$id) {
            $pdf .= \sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }

        return $pdf.\sprintf("trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", $size, $start);
    }
}
