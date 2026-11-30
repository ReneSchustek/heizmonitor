<?php

declare(strict_types=1);

namespace App\Integration\Fake;

use App\Port\BillingDocumentParserInterface;
use App\Port\Dto\ParsedValue;
use App\ValueObject\DocumentPage;

/**
 * Ein Leser für ein bewusst einfaches Format: je Zeile `Schlüssel: Wert`.
 *
 * Er ist keine Nachbildung einer echten Abrechnung, sondern die Möglichkeit, den Weg
 * dahinter zu bauen und zu prüfen — Zuordnung, Korrektur, Gegenüberstellung —, bevor ein
 * einziges PDF gelesen wird.
 *
 * Auch er nennt für jeden Wert seine Fundstelle. Ohne die wäre er als Vorbild
 * unbrauchbar: Der erste echte Leser würde sie dann auch weglassen.
 *
 * Registriert ausschließlich in `dev` und `test`.
 */
final class FakeBillingDocumentParser implements BillingDocumentParserInterface
{
    public function name(): string
    {
        return 'Attrappe Abrechnung';
    }

    public function timeout(): int
    {
        // Sekunden; die Attrappe wartet auf nichts, der Wert erfüllt nur die Schnittstelle.
        return 10;
    }

    /**
     * @param list<DocumentPage> $pages
     */
    public function supports(array $pages): bool
    {
        foreach ($pages as $page) {
            if (str_ends_with(mb_strtolower($page->file), PlainTextReader::EXTENSION)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<DocumentPage> $pages
     *
     * @return list<ParsedValue>
     */
    public function parse(array $pages): array
    {
        $values = [];

        foreach ($pages as $page) {
            foreach (explode("\n", $page->text) as $number => $line) {
                $line = trim($line);

                // Leerzeilen und Zeilen ohne Trennzeichen werden übergangen. Geraten wird
                // nichts: Was nicht als Wertzeile erkennbar ist, ist keine.
                if ('' === $line || !str_contains($line, ':')) {
                    continue;
                }

                [$key, $value] = explode(':', $line, 2);

                $values[] = new ParsedValue(
                    trim($key),
                    trim($value),
                    $page->file,
                    $page->number,
                    $line,
                    null,
                    $number + 1,
                    $page->origin,
                );
            }
        }

        return $values;
    }
}
