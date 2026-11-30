<?php

declare(strict_types=1);

namespace App\Service;

use App\Port\BillingDocumentParserInterface;
use App\ValueObject\DocumentPage;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Findet den Auswerter, der zu einem Dokument gehört.
 *
 * Die Zuordnung ist eine Frage an die Auswerter, keine Liste hier. Jeder prüft selbst,
 * ob er mit der Datei etwas anfangen kann; eine Tabelle an dieser Stelle müsste bei jedem
 * neuen Abrechner mitgepflegt werden und wäre die erste Stelle, die man vergisst.
 *
 * Findet sich keiner, wird nicht geraten. Das Ergebnis ist dann leer, und der Aufrufer
 * weist das Dokument ab. Ein Auswerter, der ein fremdes Formular „irgendwie" liest, liefert
 * Zahlen, die niemand als falsch erkennt.
 */
final readonly class BillingDocumentParsers
{
    /**
     * @param iterable<BillingDocumentParserInterface> $parsers
     */
    public function __construct(
        #[AutowireIterator('app.billing_document_parser')]
        private iterable $parsers,
    ) {
    }

    /**
     * Der zuständige Auswerter für diesen Beleg — oder keiner.
     *
     * @param list<DocumentPage> $pages
     */
    public function forPages(array $pages): ?BillingDocumentParserInterface
    {
        foreach ($this->parsers as $parser) {
            if ($parser->supports($pages)) {
                return $parser;
            }
        }

        return null;
    }
}
