<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\TestCase;

/**
 * Jede Umgebungsvariable, die die Anwendung liest, reicht der Stapel auch durch.
 *
 * Eine Variable, die der Stapel nicht nennt, meldet sich nicht. Die Anwendung nimmt dann
 * den Wert aus der `.env` des Abbilds; wer ihn in `.env.docker` ändert, ändert nichts.
 * Betroffen wären etwa die Grenzen der Abrechnungsdokumente und das Zeitlimit der Anlagen.
 *
 * Die Namen kommen aus dem Bestand, nicht aus einer Liste hier: aus jeder
 * `%env(...)%`-Stelle in Konfiguration und Quelltext.
 */
final class StackEnvironmentTest extends TestCase
{
    public function testTheStackPassesEveryVariableTheApplicationReads(): void
    {
        $read = self::readVariables();
        self::assertContains('APP_SECRET', $read, 'Es wurde keine gelesene Umgebungsvariable gefunden.');

        self::assertSame(
            [],
            self::missingFrom(self::stackVariables((string) file_get_contents(self::projectDir().'/compose.yaml')), $read),
            'Diese Variablen liest die Anwendung, der Stapel reicht sie aber nicht durch.',
        );
    }

    public function testTheGuardWouldNoticeAMissingOne(): void
    {
        // Ohne Gegenprobe wäre die Prüfung oben eine grüne Zeile ohne Aussage.
        $compose = "x-app-environment: &app-environment\n  APP_ENV: prod\n  APP_SECRET: \${APP_SECRET}\n\nservices:\n";

        self::assertSame(['CONNECTION_TIMEOUT'], self::missingFrom(self::stackVariables($compose), ['APP_SECRET', 'CONNECTION_TIMEOUT']));
    }

    public function testReadsTheNameBehindAProcessor(): void
    {
        self::assertSame(['BILLING_DOCUMENT_MAX_BYTES'], self::variablesIn("max: '%env(int:BILLING_DOCUMENT_MAX_BYTES)%'"));
        self::assertSame(['DATABASE_URL'], self::variablesIn("url: '%env(resolve:DATABASE_URL)%'"));
    }

    /**
     * @param list<string> $stack
     * @param list<string> $read
     *
     * @return list<string>
     */
    private static function missingFrom(array $stack, array $read): array
    {
        return array_values(array_diff($read, $stack));
    }

    /**
     * @return list<string>
     */
    private static function readVariables(): array
    {
        $names = [];
        $sources = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::projectDir().'/config', \FilesystemIterator::SKIP_DOTS));

        foreach ([...$sources, ...new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::projectDir().'/src', \FilesystemIterator::SKIP_DOTS))] as $file) {
            if ($file instanceof \SplFileInfo && \in_array($file->getExtension(), ['yaml', 'php'], true)) {
                $names = [...$names, ...self::variablesIn((string) file_get_contents($file->getPathname()))];
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private static function variablesIn(string $content): array
    {
        preg_match_all('/%env\((?:[a-z_]+:)*(?<name>[A-Z][A-Z0-9_]*)\)%/', $content, $matches);

        return array_values(array_unique($matches['name']));
    }

    /**
     * Die Schlüssel des gemeinsamen Umgebungsblocks von Anwendung und Arbeiter.
     *
     * @return list<string>
     */
    private static function stackVariables(string $compose): array
    {
        $block = strstr($compose, 'x-app-environment:');
        self::assertIsString($block, 'Die Stapelvorlage führt keinen gemeinsamen Umgebungsblock.');

        $block = strstr($block, "\nservices:", true);
        self::assertIsString($block, 'Nach dem Umgebungsblock folgen keine Dienste.');

        preg_match_all('/^  (?<name>[A-Z][A-Z0-9_]*):/m', $block, $matches);

        return $matches['name'];
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 3);
    }
}
