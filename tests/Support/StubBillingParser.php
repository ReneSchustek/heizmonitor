<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Port\BillingDocumentParserInterface;
use App\Port\Dto\ParsedValue;
use App\Port\Exception\IntegrationException;
use App\ValueObject\DocumentPage;

/**
 * Ein Auswerter, der genau das liefert, was die Prüfung ihm vorgibt.
 *
 * Gedacht für die Fälle, die ein richtiger Auswerter gar nicht herstellen kann: einen Wert
 * ohne Seite, einen Schlüssel, den niemand kennt, einen Lesefehler mitten im Dokument. Die
 * Anwendung muss auch dann noch das Richtige tun — und ohne diesen Stellvertreter ließe
 * sich das nur behaupten.
 */
final class StubBillingParser implements BillingDocumentParserInterface
{
    /**
     * @param list<ParsedValue> $values
     */
    public function __construct(
        private readonly array $values = [],
        private readonly bool $supports = true,
        private readonly ?IntegrationException $failure = null,
    ) {
    }

    public function name(): string
    {
        return 'Stellvertreter';
    }

    public function timeout(): int
    {
        return 5;
    }

    /**
     * @param list<DocumentPage> $pages
     */
    public function supports(array $pages): bool
    {
        return $this->supports;
    }

    /**
     * @param list<DocumentPage> $pages
     *
     * @return list<ParsedValue>
     */
    public function parse(array $pages): array
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }

        return $this->values;
    }
}
