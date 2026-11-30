<?php

declare(strict_types=1);

namespace App\Port\Dto;

use App\Enum\DocumentTextOrigin;

/**
 * Ein aus einem Dokument gelesener Wert — mit der Stelle, an der er stand.
 *
 * Kein importierter Wert ohne Quelle. Datei, Seite und der Ausschnitt, in dem er
 * gefunden wurde, gehören dazu. Ohne sie ließe sich eine Zahl später weder prüfen noch
 * bestreiten.
 *
 * Der Wert bleibt eine Zeichenkette, so wie er im Dokument stand. Umgerechnet wird später
 * und an einer Stelle, die weiß, worum es geht — nicht beim Lesen.
 */
final readonly class ParsedValue
{
    public function __construct(
        public string $key,
        public string $value,
        public string $file,
        public ?int $page = null,
        public ?string $excerpt = null,
        public ?string $unit = null,
        /** Die Zeile auf der Seite — so genau, wie ein Textauszug die Stelle benennen kann. */
        public ?int $line = null,
        /**
         * Ob der Text gelesen oder erkannt wurde.
         *
         * Ein erkannter Wert ist eine Vermutung mit Fundstelle. Eine Texterkennung
         * verwechselt 8 und 6, 1 und 7; wer das nicht sieht, hält sie für eine Ablesung —
         * und ein Zahlendreher wandert unbemerkt in eine Kostenverteilung.
         */
        public DocumentTextOrigin $origin = DocumentTextOrigin::Read,
    ) {
    }
}
