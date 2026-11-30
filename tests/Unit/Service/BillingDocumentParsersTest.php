<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\DocumentTextOrigin;
use App\Port\Exception\UnexpectedResponseException;
use App\Service\BillingDocumentParsers;
use App\Tests\Support\StubBillingParser;
use App\ValueObject\DocumentPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Auswahl des zuständigen Auswerters.
 *
 * Findet sich keiner, wird nicht geraten. Das Ergebnis ist dann leer, und der Aufrufer
 * weist das Dokument ab — ein Auswerter, der ein fremdes Formular „irgendwie" liest,
 * liefert Zahlen, die niemand als falsch erkennt.
 */
#[CoversClass(BillingDocumentParsers::class)]
final class BillingDocumentParsersTest extends TestCase
{
    public function testTheFirstResponsibleParserIsChosen(): void
    {
        $responsible = new StubBillingParser(supports: true);
        $parsers = new BillingDocumentParsers([new StubBillingParser(supports: false), $responsible]);

        self::assertSame($responsible, $parsers->forPages($this->pages()));
    }

    public function testNothingComesBackWhenNobodyIsResponsible(): void
    {
        $parsers = new BillingDocumentParsers([new StubBillingParser(supports: false)]);

        self::assertNull($parsers->forPages($this->pages()));
    }

    public function testAnUnreadableFileIsPassedOnAsAFault(): void
    {
        // Ein Lesefehler ist etwas anderes als „nicht zuständig". Ihn hier zu verschlucken
        // machte aus einem defekten Dokument ein fremdes.
        $parsers = new BillingDocumentParsers([
            new class implements \App\Port\BillingDocumentParserInterface {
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
                    throw new UnexpectedResponseException('Der Beleg ließ sich nicht lesen.');
                }

                /**
                 * @param list<DocumentPage> $pages
                 *
                 * @return list<\App\Port\Dto\ParsedValue>
                 */
                public function parse(array $pages): array
                {
                    return [];
                }
            },
        ]);

        $this->expectException(UnexpectedResponseException::class);

        $parsers->forPages($this->pages());
    }

    /**
     * @return list<DocumentPage>
     */
    private function pages(): array
    {
        return [new DocumentPage(1, 'beleg.pdf', 'Techem Heizkostenabrechnung', DocumentTextOrigin::Read)];
    }
}
