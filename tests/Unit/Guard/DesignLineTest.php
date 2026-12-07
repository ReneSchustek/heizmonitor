<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die Gestaltungslinie über den tatsächlichen Bestand.
 *
 * Gehalten werden die Vorlagen ohne feste Farben und ohne unübersetzten Text, und die
 * Namen der Farbbelegungen. Ein Name, den nur die dunkle Belegung führt, lässt die helle
 * Seite ohne Wert, und das fällt erst beim Benutzer auf.
 */
final class DesignLineTest extends TestCase
{
    #[DataProvider('templates')]
    public function testTemplateCarriesNoHardcodedColor(string $path): void
    {
        $findings = (new TemplateGuard())->findHardcodedColors(self::read($path));

        self::assertSame([], $findings, self::report($path, $findings));
    }

    #[DataProvider('templates')]
    public function testTemplateCarriesNoUntranslatedText(string $path): void
    {
        $findings = (new TemplateGuard())->findUntranslatedText(self::read($path));

        self::assertSame([], $findings, self::report($path, $findings));
    }

    public function testTheDarkPaletteAddsNoNamesOfItsOwn(): void
    {
        $css = self::read('assets/styles/app.css');

        $light = self::namesIn($css, ':root {');
        $dark = self::namesIn($css, '[data-theme="dark"] {');

        self::assertNotEmpty($light, 'Die helle Belegung wurde nicht gefunden.');
        self::assertNotEmpty($dark, 'Die dunkle Belegung wurde nicht gefunden.');

        self::assertSame(
            [],
            array_values(array_diff($dark, $light)),
            'Die dunkle Belegung führt Namen, die die helle nicht kennt.',
        );
    }

    public function testThePageColumnCannotOutgrowTheScreen(): void
    {
        // `1fr` allein wächst mit dem Inhalt. Eine breite Tabelle schöbe dann die ganze Seite aus
        // dem Bild, statt in ihrem eigenen Rahmen zu scrollen.
        self::assertStringNotContainsString('grid-template-columns: 1fr;', self::read('assets/styles/app.css'));
    }

    public function testEveryCommentInTheStylesheetIsOpened(): void
    {
        // Fehlt ein `/*`, wird der Text Teil des Selektors, und der Browser verwirft die Regel
        // danach still. Die Seite lädt, nur fehlt die Gestaltung.
        $code = preg_replace('#/\*.*?\*/#s', '', self::read('assets/styles/app.css'));

        self::assertStringNotContainsString('*/', (string) $code);
    }

    public function testTheLineWidthIsNeverUsedAsAColor(): void
    {
        // `--hairline` ist eine Breite. An der Stelle einer Farbe verwirft der Browser die ganze
        // Angabe, und der Rahmen fehlt ohne jede Meldung.
        self::assertDoesNotMatchRegularExpression(
            '/(solid|stroke:|fill:|color:)\s+var\(--hairline\)/',
            self::read('assets/styles/app.css'),
        );
    }

    /**
     * Ohne ausdrückliche Wahl bleibt die Seite hell.
     *
     * Sie folgt nicht dem Betriebssystem: Eine Messwarte, die beim ersten Aufruf dunkel
     * steht, weil irgendwo ein Schalter steht, überrascht mehr, als sie nützt. Ein
     * versehentlich wieder eingefügter `prefers-color-scheme`-Block kehrte das um, ohne
     * dass es jemandem auffiele — außer dem, der die Anwendung zum ersten Mal öffnet.
     */
    public function testTheSystemSettingDoesNotDecideTheAppearance(): void
    {
        self::assertStringNotContainsString('prefers-color-scheme', self::read('assets/styles/app.css'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        $root = self::projectDir().'/templates';

        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen(self::projectDir()) + 1));

            yield $relative => [$relative];
        }
    }

    /**
     * Liest die Namen aus einem Block, der bei der Kopfzeile beginnt und bei der nächsten
     * schließenden Klammer am Zeilenanfang endet.
     *
     * @return list<string>
     */
    private static function namesIn(string $css, string $header): array
    {
        $start = strpos($css, $header);

        if (false === $start) {
            return [];
        }

        $start += \strlen($header);
        $end = strpos($css, '}', $start);
        $block = false === $end ? substr($css, $start) : substr($css, $start, $end - $start);

        preg_match_all('/--([a-z0-9-]+)\s*:/', $block, $matches);

        $names = $matches[1];
        sort($names);

        return $names;
    }

    private static function read(string $relative): string
    {
        $content = file_get_contents(self::projectDir().'/'.$relative);

        self::assertIsString($content, \sprintf('Datei nicht lesbar: %s', $relative));

        return $content;
    }

    /**
     * @param list<string> $findings
     */
    private static function report(string $path, array $findings): string
    {
        return \sprintf("%s\n  %s", $path, implode("\n  ", $findings));
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 3);
    }
}
