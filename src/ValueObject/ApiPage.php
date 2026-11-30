<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Eine Seite der Schnittstelle: die Einträge und der Zeiger auf die nächste.
 *
 * Kein Gesamtzähler. Ein `COUNT(*)` über Millionen Messwerte kostet bei jedem Aufruf so
 * viel wie die Seite selbst — für eine Zahl, die der Aufrufer meist gar nicht braucht. Wer
 * bis zum Ende blättert, erkennt es am fehlenden Zeiger.
 */
final readonly class ApiPage
{
    /**
     * @param list<array<string, mixed>> $items
     * @param ?string                    $next  der Zeiger auf die nächste Seite; `null` heißt: das war alles
     */
    public function __construct(
        public array $items,
        public ?string $next = null,
    ) {
    }

    /**
     * Die Antwort, wie sie hinausgeht.
     *
     * @return array{data: list<array<string, mixed>>, next: ?string}
     */
    public function toArray(): array
    {
        return ['data' => $this->items, 'next' => $this->next];
    }
}
