<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die Grenze zwischen Oberfläche und Steuerung, über den tatsächlichen Bestand.
 *
 * Kein Steuerbefehl aus einem Controller heraus. Ein Controller ruft den
 * Steuerungsdienst; er kennt weder Anlage noch Warteschlange noch Ausführung. Ohne diese
 * Grenze gäbe es am Ende drei Wege, eine Temperatur zu setzen — und nur einer davon führte
 * ins Protokoll.
 *
 * Geprüft wird der Bestand und nicht die Absicht: Jede Datei unter `src/Controller/` wird
 * gelesen.
 *
 * Die Aufzählung der Anbindungsarten bleibt erlaubt — sie füllt ein Auswahlfeld und
 * spricht mit keiner Anlage.
 */
final class ControlBoundaryTest extends TestCase
{
    /**
     * Was in einem Controller nichts zu suchen hat — und wodurch es zu ersetzen ist.
     *
     * Die Grenze verläuft an der lebenden Anlage, nicht an der Aufzählung. Ein
     * Controller darf fragen, welche Arten von Anbindung es gibt — das ist eine Auswahl für
     * ein Formular. Er darf sich keine einsatzbereite Anbindung geben lassen und schon gar
     * nichts an sie senden.
     *
     * @var array<string, string>
     */
    private const array FORBIDDEN = [
        'providers->for(' => 'HeatingControlService',
        '->readAll(' => 'HeatingControlService',
        'SmartHomeProviderInterface' => 'HeatingControlService',
        'ControlExecutor' => 'HeatingControlService',
        'ExecuteControlCommand' => 'HeatingControlService',
        'ControlAction' => 'HeatingControlService',
    ];

    #[DataProvider('controllers')]
    public function testAControllerHoldsNoControlLogic(string $path): void
    {
        $source = self::read($path);
        $findings = [];

        foreach (self::FORBIDDEN as $term => $instead) {
            if (str_contains($source, $term)) {
                $findings[] = \sprintf('%s — stattdessen %s aufrufen', $term, $instead);
            }
        }

        self::assertSame([], $findings, \sprintf("%s\n  %s", $path, implode("\n  ", $findings)));
    }

    public function testTheCheckWouldNoticeOne(): void
    {
        // Ohne diesen Test wäre die Prüfung oben eine grüne Zeile, die auch dann grün
        // bliebe, wenn sie gar nichts mehr sucht.
        $source = '<?php class X { public function y() { $this->providers->for($c)->readAll(); } }';
        $findings = [];

        foreach (self::FORBIDDEN as $term => $instead) {
            if (str_contains($source, $term)) {
                $findings[] = $term;
            }
        }

        self::assertSame(['providers->for(', '->readAll('], $findings);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function controllers(): iterable
    {
        $root = self::projectDir().'/src/Controller';

        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen(self::projectDir()) + 1));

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
