<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Enum\ExportFormat;

/**
 * Der Export als JSON — für andere Programme.
 *
 * Ein Feld von Objekten, Zeile für Zeile geschrieben. `json_encode` über die ganze Reihe
 * hielte sie zuerst als Feld im Arbeitsspeicher; hier entsteht die Klammer von Hand und
 * jedes Objekt einzeln.
 *
 * Zahlen bleiben Zeichenketten, wie sie aus der Datenbank kommen. Ein Betrag mit zwei
 * Nachkommastellen als Gleitkommazahl durch JSON gereicht kommt beim Empfänger um Cents
 * daneben an.
 */
final readonly class JsonExportWriter implements ExportWriter
{
    public function supports(ExportFormat $format): bool
    {
        return ExportFormat::Json === $format;
    }

    public function write(string $path, array $header, iterable $rows): int
    {
        $handle = fopen($path, 'wb');

        if (false === $handle) {
            throw new \RuntimeException(\sprintf('Die Datei "%s" ließ sich nicht anlegen.', basename($path)));
        }

        fwrite($handle, '[');
        $written = 0;

        foreach ($rows as $row) {
            fwrite($handle, (0 === $written ? '' : ',')."\n".json_encode($row, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
            ++$written;
        }

        fwrite($handle, "\n]\n");
        fclose($handle);

        return $written;
    }
}
