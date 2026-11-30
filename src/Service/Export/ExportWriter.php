<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Enum\ExportFormat;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Ein Schreiber für ein Ausgabeformat.
 *
 * Jeder schreibt im Strom. Er bekommt die Zeilen als Folge und gibt sie einzeln weiter;
 * keiner sammelt sie erst. Zwei Jahre Messwerte sind Millionen Zeilen — gesammelt wäre das
 * der ganze Export im Arbeitsspeicher.
 *
 * Ein neues Format ist eine neue Klasse und keine Zeile in einer Verzweigung. Wer sie
 * anlegt, wird von selbst eingesammelt.
 */
#[AutoconfigureTag('app.export_writer')]
interface ExportWriter
{
    public function supports(ExportFormat $format): bool;

    /**
     * Schreibt die Zeilen in eine Datei und gibt zurück, wie viele es waren.
     *
     * @param array<string, string>          $header Schlüssel und Überschrift, in Ausgabereihenfolge
     * @param iterable<array<string, mixed>> $rows
     */
    public function write(string $path, array $header, iterable $rows): int;
}
