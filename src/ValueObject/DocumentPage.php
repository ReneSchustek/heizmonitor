<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\DocumentTextOrigin;

/**
 * Eine Seite eines Abrechnungsdokuments als Text — und woher dieser Text stammt.
 *
 * Die Seite kennt ihre Datei. Ein Beleg aus neunzehn Aufnahmen hat neunzehn Dateien und
 * neunzehn Seiten; ohne den Dateinamen an der Seite nennt die Fundstelle eine Seitenzahl,
 * zu der niemand mehr die Aufnahme findet.
 *
 * Die Herkunft reist mit. Ein Beleg kann aus einem PDF und aus Aufnahmen zugleich
 * bestehen; dann ist die eine Seite gelesen und die andere erkannt. Am Wert soll stehen,
 * was für *seine* Seite gilt — nicht, was für die Mehrheit gilt.
 */
final readonly class DocumentPage
{
    public function __construct(
        /** Die Seitenzahl im ganzen Beleg, beginnend bei 1. */
        public int $number,
        public string $file,
        public string $text,
        public DocumentTextOrigin $origin,
    ) {
    }

    /**
     * Alle Seiten hintereinander — für eine Prüfung, die nur wissen will, ob ein Wort
     * irgendwo im Beleg vorkommt.
     *
     * @param list<self> $pages
     */
    public static function joined(array $pages): string
    {
        return implode("\n", array_map(static fn (self $page): string => $page->text, $pages));
    }
}
