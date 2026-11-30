<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\DocumentTextOrigin;
use App\Port\DocumentTextSourceInterface;
use App\Port\Exception\UnexpectedResponseException;
use App\Service\DocumentText;
use App\ValueObject\DocumentPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Der Text eines Belegs, gleich woraus er besteht.
 *
 * Ein Beleg kann aus mehreren Dateien bestehen. Ein PDF bringt viele Seiten in einer
 * Datei mit, eine abfotografierte Abrechnung eine Seite je Aufnahme. Nach außen ist beides
 * dasselbe: eine durchgezählte Folge von Seiten, und jede weiß, aus welcher Datei sie kommt.
 */
#[CoversClass(DocumentText::class)]
final class DocumentTextTest extends TestCase
{
    public function testSeveralFilesBecomeOneSequenceOfPages(): void
    {
        $text = new DocumentText([
            $this->source(['Seite eins'], DocumentTextOrigin::Recognised),
        ]);

        $pages = $text->of(['/archiv/IMG_1.jpg', '/archiv/IMG_2.jpg'], 30);

        self::assertCount(2, $pages);
        self::assertSame([1, 2], array_map(static fn (DocumentPage $page): int => $page->number, $pages));
        self::assertSame(['IMG_1.jpg', 'IMG_2.jpg'], array_map(static fn (DocumentPage $page): string => $page->file, $pages));
    }

    public function testOneFileMayCarryManyPages(): void
    {
        $text = new DocumentText([$this->source(['eins', 'zwei', 'drei'], DocumentTextOrigin::Read)]);

        $pages = $text->of(['/archiv/abrechnung.pdf'], 30);

        self::assertCount(3, $pages);
        self::assertSame(3, $pages[2]->number);
        self::assertSame('abrechnung.pdf', $pages[2]->file);
    }

    public function testEveryPageKnowsWhetherItWasReadOrRecognised(): void
    {
        $text = new DocumentText([$this->source(['Abrechnung'], DocumentTextOrigin::Recognised)]);

        self::assertSame(DocumentTextOrigin::Recognised, $text->of(['/archiv/IMG_1.jpg'], 30)[0]->origin);
        self::assertSame(DocumentTextOrigin::Recognised, $text->originOf('/archiv/IMG_1.jpg'));
        self::assertTrue($text->canRead('/archiv/IMG_1.jpg'));
    }

    public function testAFileIsReadExactlyOnce(): void
    {
        // Bei neunzehn Aufnahmen wäre ein zweiter Lauf der Texterkennung eine zweite
        // Minutenrechnung. Gelesen wird deshalb einmal, und der Text wandert weiter.
        $source = $this->source(['Abrechnung'], DocumentTextOrigin::Recognised);
        $text = new DocumentText([$source]);

        $text->of(['/archiv/IMG_1.jpg', '/archiv/IMG_2.jpg'], 30);

        self::assertSame(2, $source->reads(), 'Je Datei ein Lesevorgang, kein zweiter.');
    }

    public function testWithoutASourceNothingIsGuessed(): void
    {
        $text = new DocumentText([$this->source([], DocumentTextOrigin::Read, supports: false)]);

        self::assertFalse($text->canRead('/archiv/fremd.bin'));
        self::assertNull($text->originOf('/archiv/fremd.bin'));

        $this->expectException(UnexpectedResponseException::class);

        $text->of(['/archiv/fremd.bin'], 30);
    }

    /**
     * @param list<string> $texts
     */
    private function source(array $texts, DocumentTextOrigin $origin, bool $supports = true): CountingTextSource
    {
        return new class($texts, $origin, $supports) implements CountingTextSource {
            private int $reads = 0;

            /**
             * @param list<string> $texts
             */
            public function __construct(
                private readonly array $texts,
                private readonly DocumentTextOrigin $origin,
                private readonly bool $supports,
            ) {
            }

            public function supports(string $path): bool
            {
                return $this->supports;
            }

            /**
             * @return list<string>
             */
            public function pages(string $path, int $timeout): array
            {
                ++$this->reads;

                return $this->texts;
            }

            public function origin(): DocumentTextOrigin
            {
                return $this->origin;
            }

            public function reads(): int
            {
                return $this->reads;
            }
        };
    }
}

/**
 * Eine Textquelle, die mitzählt, wie oft sie gelesen wurde.
 *
 * Ohne diese Zählung ließe sich nur behaupten, dass ein Beleg einmal gelesen wird — und
 * genau daran hängt bei neunzehn Aufnahmen eine Minutenrechnung.
 *
 * @internal
 */
interface CountingTextSource extends DocumentTextSourceInterface
{
    public function reads(): int;
}
