<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\TestCase;

/**
 * Was die Anwendung an PHP-Erweiterungen braucht, bringt das ausgelieferte Abbild mit.
 *
 * Die Entwicklungsumgebung hat mehr Erweiterungen geladen als das Abbild. Eine fehlende
 * fällt deshalb in keiner Prüfung auf, sondern erst beim ersten Aufruf im Betrieb.
 */
final class ImageExtensionTest extends TestCase
{
    /** Im Grundabbild bereits eingebaut; ein eigener Installationsschritt entfällt. */
    private const array BUNDLED = ['ctype', 'iconv'];

    public function testTheImageInstallsEveryRequiredExtension(): void
    {
        $required = self::requiredExtensions();
        self::assertContains('pdo_pgsql', $required, 'Es wurde keine verlangte Erweiterung gefunden.');

        self::assertSame(
            [],
            array_values(array_diff($required, self::BUNDLED, self::installedExtensions())),
            'Diese Erweiterungen verlangt composer.json, das Dockerfile installiert sie aber nicht.',
        );
    }

    public function testArbitraryPrecisionCallsAreDeclaredAsARequirement(): void
    {
        self::assertNotSame([], self::filesCallingBcMath(), 'Ohne Aufrufer wäre die Forderung unten ohne Anlass.');
        self::assertContains('bcmath', self::requiredExtensions());
    }

    /**
     * Ohne `pcntl` fängt der Arbeiter kein Signal ab: Beim Neustart endet er mitten in einer
     * Nachricht.
     */
    public function testTheWorkerCanBeStoppedGracefully(): void
    {
        self::assertContains('pcntl', self::requiredExtensions());
    }

    /**
     * @return list<string>
     */
    private static function requiredExtensions(): array
    {
        $manifest = json_decode((string) file_get_contents(self::projectDir().'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($manifest) && \is_array($manifest['require']));

        $extensions = [];

        foreach (array_keys($manifest['require']) as $name) {
            if (str_starts_with((string) $name, 'ext-')) {
                $extensions[] = substr((string) $name, 4);
            }
        }

        return $extensions;
    }

    /**
     * @return list<string>
     */
    private static function installedExtensions(): array
    {
        $dockerfile = (string) file_get_contents(self::projectDir().'/Dockerfile');

        self::assertSame(1, preg_match('/docker-php-ext-install\s+(?:-j\S+\s+|-j"[^"]*"\s+)?(?<names>[a-z0-9_ ]+)/', $dockerfile, $match));

        return array_values(array_filter(explode(' ', $match['names'] ?? '')));
    }

    /**
     * @return list<string>
     */
    private static function filesCallingBcMath(): array
    {
        $files = [];
        $sources = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::projectDir().'/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($sources as $file) {
            if ($file instanceof \SplFileInfo && 1 === preg_match('/\bbc(add|sub|mul|div|comp|pow|mod|round)\(/', (string) file_get_contents($file->getPathname()))) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 3);
    }
}
