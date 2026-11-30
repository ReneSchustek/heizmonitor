<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * In welcher Form ein Export herauskommt.
 *
 * Vier Formate für vier Zwecke. CSV geht in jede Tabellenkalkulation, JSON in jedes
 * Programm, Excel spart das Einstellen der Trennzeichen, und die Druckansicht ist das, was
 * jemand an den Abrechner schickt.
 *
 * Die Druckansicht ist der Weg zum PDF. Ein eigener PDF-Erzeuger wäre ein Systempaket im
 * Docker-Bild und für Fremdnutzer eine weitere Voraussetzung; der Druckdialog des Browsers
 * kann es und ist überall da. Dieselbe Entscheidung wie beim Prüfbericht.
 */
enum ExportFormat: string
{
    case Csv = 'csv';
    case Json = 'json';
    case Xlsx = 'xlsx';
    case Pdf = 'pdf';

    public function label(): string
    {
        return 'export.format.'.$this->value;
    }

    /**
     * Die Dateiendung — beim Druck gibt es keine Datei.
     */
    public function extension(): string
    {
        return self::Pdf === $this ? 'html' : $this->value;
    }

    public function mediaType(): string
    {
        return match ($this) {
            self::Csv => 'text/csv; charset=UTF-8',
            self::Json => 'application/json',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Pdf => 'text/html; charset=UTF-8',
        };
    }

    /**
     * Ob dieses Format als Datei entsteht oder als Seite zum Drucken.
     */
    public function isFile(): bool
    {
        return self::Pdf !== $this;
    }
}
