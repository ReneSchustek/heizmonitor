<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Enum\ExportFormat;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Der Export als Arbeitsmappe — für alle, die keine Trennzeichen einstellen wollen.
 *
 * Eine Bibliothek, die im Strom schreibt. Sie hält immer nur wenige Zeilen; eine, die
 * die Mappe erst im Arbeitsspeicher aufbaut, käme bei zwei Jahren Messwerten an die Grenze
 * des Prozesses.
 *
 * Zahlen gehen als Zahlen hinaus. Als Zeichenkette geschrieben ließe sich in der Mappe
 * nicht damit rechnen, und die Tabellenkalkulation zeigte einen linksbündigen Text. Beträge
 * und Mengen bleiben trotzdem Zeichenketten: Sie werden auf Nachkommastellen gerechnet, und
 * als Gleitkommazahl verlören sie am Ende Cents.
 */
final readonly class XlsxExportWriter implements ExportWriter
{
    /** Spalten, deren Werte gerechnet werden und deshalb Zeichenketten bleiben. */
    private const array EXACT = ['consumption', 'startValue', 'endValue', 'amount'];

    public function supports(ExportFormat $format): bool
    {
        return ExportFormat::Xlsx === $format;
    }

    public function write(string $path, array $header, iterable $rows): int
    {
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_values($header)));

        $written = 0;

        foreach ($rows as $row) {
            $writer->addRow(new Row(array_map($this->cell(...), $this->values(array_keys($header), $row))));
            ++$written;
        }

        $writer->close();

        return $written;
    }

    /**
     * Die Werte einer Zeile in der Reihenfolge der Kopfzeile.
     *
     * @param list<string>         $columns
     * @param array<string, mixed> $row
     *
     * @return list<mixed>
     */
    private function values(array $columns, array $row): array
    {
        $values = [];

        foreach ($columns as $column) {
            $values[] = $this->value($column, $row[$column] ?? null);
        }

        return $values;
    }

    /**
     * Raum- und Gerätenamen vergibt der Benutzer frei. Von selbst machte die Bibliothek aus
     * einem Text mit führendem `=` eine Formel; hier bleibt er Text.
     */
    private function cell(mixed $value): Cell
    {
        if (\is_string($value) && str_starts_with($value, '=')) {
            return new StringCell($value);
        }

        \assert(null === $value || \is_scalar($value));

        return Cell::fromValue($value);
    }

    private function value(string $column, mixed $value): mixed
    {
        if (\in_array($column, self::EXACT, true) || !\is_string($value) || !is_numeric($value)) {
            return $value;
        }

        return str_contains($value, '.') ? (float) $value : (int) $value;
    }
}
