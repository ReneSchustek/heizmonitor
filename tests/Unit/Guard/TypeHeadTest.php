<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Jeder Typ im Bestand trägt einen Kopf, auch Testklassen und Wanderungen.
 *
 * Ein Kopf sagt, wofür es den Typ gibt, und das steht in keiner Signatur. Ohne Prüfung fehlt er
 * zuerst dort, wo es eilig war. Die Fälle mit selbst gebauten Quelltexten zeigen, dass der Prüfer
 * auch anschlägt; sonst wäre sein leeres Ergebnis über den Bestand keine Aussage.
 */
final class TypeHeadTest extends TestCase
{
    /** @var list<string> */
    private const array DIRECTORIES = ['src', 'tests', 'migrations'];

    public function testEveryTypeInTheCodebaseHasAHead(): void
    {
        $findings = [];

        foreach (self::phpFiles() as $relative) {
            $content = file_get_contents(self::projectDir().'/'.$relative);

            if (false === $content) {
                throw new \RuntimeException(\sprintf('Datei "%s" ist nicht lesbar.', $relative));
            }

            foreach ((new TypeHeadGuard())->findTypesWithoutHead($content) as $finding) {
                $findings[] = $relative.', '.$finding;
            }
        }

        self::assertSame([], $findings, implode("\n", $findings));
    }

    public function testTheWalkReachesTheCodebase(): void
    {
        // Ein falscher Pfad ergäbe null Dateien und damit ein grünes Ergebnis ohne Aussage.
        self::assertContains('src/Kernel.php', self::phpFiles());
        self::assertContains('tests/Unit/Guard/TypeHeadTest.php', self::phpFiles());
    }

    #[DataProvider('typesWithoutHead')]
    public function testTheGuardNoticesAMissingHead(string $declaration, string $expected): void
    {
        self::assertSame([$expected], (new TypeHeadGuard())->findTypesWithoutHead("<?php\n\n".$declaration));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function typesWithoutHead(): iterable
    {
        yield 'Klasse' => ['final class Thing {}', 'Zeile 3: Thing'];
        yield 'Schnittstelle' => ['interface Thing {}', 'Zeile 3: Thing'];
        yield 'Trait' => ['trait Thing {}', 'Zeile 3: Thing'];
        yield 'Enum' => ['enum Thing {}', 'Zeile 3: Thing'];
        yield 'nur ein Attribut darüber' => ["#[Attr]\nfinal class Thing {}", 'Zeile 4: Thing'];
        yield 'nur ein einfacher Kommentar darüber' => ["// Text\nclass Thing {}", 'Zeile 4: Thing'];
        yield 'Kopf der vorigen Methode' => ["/** Kopf. */\nfunction a() {}\nclass Thing {}", 'Zeile 5: Thing'];
    }

    #[DataProvider('typesWithHead')]
    public function testAHeadIsRecognised(string $declaration): void
    {
        self::assertSame([], (new TypeHeadGuard())->findTypesWithoutHead("<?php\n\n".$declaration));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function typesWithHead(): iterable
    {
        yield 'direkt darüber' => ["/** Kopf. */\nclass Thing {}"];
        yield 'mit Modifizierern' => ["/** Kopf. */\nfinal readonly class Thing {}"];
        yield 'über dem Attribut' => ["/** Kopf. */\n#[Attr]\nfinal class Thing {}"];
        yield 'über mehreren Attributen mit Klammern' => [
            "/** Kopf. */\n#[Attr(['a' => [1, 2]])]\n#[Other]\nclass Thing {}",
        ];
        yield 'über einem Kommentar zwischen den Attributen' => ["/** Kopf. */\n#[Attr]\n// Grund.\n#[Other]\nclass Thing {}"];
    }

    #[DataProvider('noTypeDeclarations')]
    public function testOnlyDeclarationsCount(string $code): void
    {
        self::assertSame([], (new TypeHeadGuard())->findTypesWithoutHead("<?php\n\n".$code));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function noTypeDeclarations(): iterable
    {
        yield 'Klassenname als Konstante' => ['$name = Thing::class;'];
        yield 'anonyme Klasse' => ['$thing = new class {};'];
        yield 'keine Deklaration' => ['echo 1;'];
    }

    /**
     * @return list<string> Pfade relativ zum Projekt, mit Schrägstrichen
     */
    private static function phpFiles(): array
    {
        $paths = [];

        foreach (self::DIRECTORIES as $directory) {
            /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::projectDir().'/'.$directory, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($files as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                    $paths[] = str_replace('\\', '/', substr($file->getPathname(), \strlen(self::projectDir()) + 1));
                }
            }
        }

        return $paths;
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 3);
    }
}
