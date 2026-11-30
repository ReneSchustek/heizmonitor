<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die Grenze zwischen Anwendung und Anbindung, über den tatsächlichen Bestand.
 *
 * Zwei Aussagen: Kein Herstellerbegriff verlässt `src/Integration/`, und der Prüfer, der
 * das feststellt, funktioniert auch — sonst wäre er eine grüne Zeile ohne Aussage.
 */
final class PortBoundaryTest extends TestCase
{
    #[DataProvider('sourceFiles')]
    public function testNoVendorTermLeavesTheIntegration(string $path): void
    {
        $findings = (new VendorTermGuard())->findVendorTerms(self::read($path));

        self::assertSame([], $findings, \sprintf("%s\n  %s", $path, implode("\n  ", $findings)));
    }

    public function testTheGuardWouldNoticeOne(): void
    {
        // Ohne diesen Test wäre der Prüfer oben eine grüne Zeile, die auch dann grün
        // bliebe, wenn er gar nichts mehr sucht.
        $findings = (new VendorTermGuard())->findVendorTerms('<?php $client = new FritzClient();');

        self::assertCount(1, $findings);
        self::assertStringContainsString('fritz', $findings[0]);
    }

    public function testAWordThatMerelyContainsATermIsNoFinding(): void
    {
        // „domain" enthält „ain", ist aber kein Herstellerbegriff. Ein Prüfer, der das
        // meldet, wird nach dem dritten Fehlalarm abgeschaltet.
        self::assertSame([], (new VendorTermGuard())->findVendorTerms('<?php $domain = "example.org";'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sourceFiles(): iterable
    {
        $root = self::projectDir().'/src';

        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen(self::projectDir()) + 1));

            // Unter `src/Integration/` gehören die Begriffe hin — dort steht die Anbindung.
            if (str_starts_with($relative, 'src/Integration/')) {
                continue;
            }

            yield $relative => [$relative];
        }
    }

    private static function read(string $relative): string
    {
        $content = file_get_contents(self::projectDir().'/'.$relative);

        self::assertIsString($content, \sprintf('Datei nicht lesbar: %s', $relative));

        return $content;
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 3);
    }
}
