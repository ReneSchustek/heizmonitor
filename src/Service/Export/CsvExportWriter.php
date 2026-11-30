<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Enum\ExportFormat;

/**
 * Der Export als CSV — für Tabellenkalkulationen.
 *
 * Semikolon als Trenner und Komma als Dezimaltrenner. Das ist die deutsche
 * Voreinstellung; mit Komma als Trenner zerlegte eine deutsche Tabellenkalkulation jede
 * Dezimalzahl in zwei Spalten.
 *
 * Ein Steuerzeichen am Anfang. Ohne es hält eine Tabellenkalkulation die Datei für
 * Latin-1 und macht aus „Küche" ein „KÃ¼che".
 *
 * Zeile für Zeile geschrieben. Ein Export über zwei Jahre entsteht damit ohne
 * Speicherüberlauf.
 */
final readonly class CsvExportWriter implements ExportWriter
{
    /** Zeichen, mit denen eine Tabellenkalkulation eine Zelle als Formel liest. */
    private const array FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    public function __construct(
        private GermanValue $german,
    ) {
    }

    public function supports(ExportFormat $format): bool
    {
        return ExportFormat::Csv === $format;
    }

    public function write(string $path, array $header, iterable $rows): int
    {
        $handle = fopen($path, 'wb');

        if (false === $handle) {
            throw new \RuntimeException(\sprintf('Die Datei "%s" ließ sich nicht anlegen.', basename($path)));
        }

        // Das Steuerzeichen für UTF-8. Es steht vor der Kopfzeile und nirgends sonst.
        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, array_values($header), ';', '"', '');

        $columns = array_keys($header);
        $written = 0;

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $column): string => $this->cell($row[$column] ?? null), $columns), ';', '"', '');
            ++$written;
        }

        fclose($handle);

        return $written;
    }

    /**
     * Ein Zellwert, den eine Tabellenkalkulation nicht als Formel ausführt.
     *
     * Raum- und Gerätenamen vergibt der Benutzer frei. Beginnt einer mit `=`, `+`, `-` oder `@`,
     * rechnet die Tabellenkalkulation ihn beim Öffnen aus — bis hin zum Aufruf fremder
     * Programme. Das vorangestellte Hochkomma macht ihn zu Text; Zahlen bleiben Zahlen.
     */
    private function cell(mixed $value): string
    {
        $text = $this->german->of($value);

        if ('' === $text || !\in_array($text[0], self::FORMULA_STARTS, true) || is_numeric(str_replace(',', '.', $text))) {
            return $text;
        }

        return "'".$text;
    }
}
