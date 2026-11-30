<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die Grenze zwischen eigener Messung und fremder Abrechnung, über den tatsächlichen
 * Bestand.
 *
 * Das ist die Regel, wegen der es das Projekt gibt — und die, deren Verletzung am
 * teuersten wäre: Eine aus Heizaktivität gerechnete Verbrauchszahl sähe aus wie eine
 * Messung, wäre eine Schätzung mit unbekanntem Fehler und stünde ausgerechnet in dem
 * Papier, das zum Abrechner geht.
 *
 * Zwei Aussagen: Nirgends im Bestand entsteht aus Heizaktivität ein Verbrauchswert, und der
 * Prüfer, der das feststellt, funktioniert auch — sonst wäre er eine grüne Zeile ohne
 * Aussage.
 */
final class ConversionBoundaryTest extends TestCase
{
    #[DataProvider('sourceFiles')]
    public function testNoConsumptionIsDerivedFromHeatingActivity(string $path): void
    {
        $findings = (new ConversionGuard())->findConversions(self::read($path));

        self::assertSame([], $findings, \sprintf("%s\n  %s", $path, implode("\n  ", $findings)));
    }

    public function testTheGuardWouldNoticeAQuantityBuiltFromHeatingHours(): void
    {
        // Ohne diesen Test wäre der Prüfer oben eine grüne Zeile, die auch dann grün bliebe,
        // wenn er gar nichts mehr sucht.
        $findings = (new ConversionGuard())->findConversions(
            '<?php $units = Quantity::of((string) ($activity->hours() * 1.6));',
        );

        self::assertNotSame([], $findings);
        self::assertStringContainsString('Menge aus Heizaktivität gebaut', $findings[0]);
    }

    public function testTheGuardWouldNoticeAConsumptionComputedFromActivity(): void
    {
        $findings = (new ConversionGuard())->findConversions(
            '<?php $consumptionUnits = $heatingSeconds / 3600 * $faktor;',
        );

        self::assertNotSame([], $findings);
        self::assertStringContainsString('Verbrauch aus verrechneter Heizaktivität', $findings[0]);
    }

    public function testAConsumptionTakenFromTheReadingIsNoFinding(): void
    {
        // `$consumption = $reading->getConsumption()` ist genau das, was erlaubt ist: Der
        // abgerechnete Wert wird gelesen, nicht gerechnet. Ein Prüfer, der das meldet, wird
        // nach dem dritten Fehlalarm abgeschaltet.
        self::assertSame([], (new ConversionGuard())->findConversions(
            '<?php $consumption = $reading->getConsumption();',
        ));
    }

    public function testTheGuardWouldNoticeAnActivityShownAsAQuantity(): void
    {
        $findings = (new ConversionGuard())->findConversions('{{ (room.activity.hours * 1.6)|quantity }}');

        self::assertNotSame([], $findings);
        self::assertStringContainsString('Heizaktivität als Menge dargestellt', $findings[0]);
    }

    public function testTimeArithmeticIsNoFinding(): void
    {
        // Die halbe Anwendung rechnet mit Sekunden. Verboten ist nicht die Rechnung, sondern
        // dass daraus eine Verbrauchsgröße wird.
        self::assertSame([], (new ConversionGuard())->findConversions(
            '<?php return ($moment->getTimestamp() - $from->getTimestamp()) / $seconds * self::WIDTH;',
        ));
    }

    public function testAQuantityFromAReadingIsNoFinding(): void
    {
        self::assertSame([], (new ConversionGuard())->findConversions(
            '<?php $total = Quantity::of($block->consumption, $device->getKind()->unit());',
        ));
    }

    /**
     * Der Bestand: alles unter `src/` und alle Vorlagen.
     *
     * Die Vorlagen gehören dazu, weil der Bericht dort entsteht — und weil eine Umrechnung
     * „nur für die Anzeige" genau der Weg wäre, auf dem sie in den Bestand käme.
     *
     * @return iterable<string, array{string}>
     */
    public static function sourceFiles(): iterable
    {
        foreach (['src' => '.php', 'templates' => '.twig'] as $directory => $suffix) {
            /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::projectDir().'/'.$directory, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($files as $file) {
                if (!$file->isFile() || !str_ends_with($file->getFilename(), $suffix)) {
                    continue;
                }

                $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen(self::projectDir()) + 1));

                yield $relative => [$relative];
            }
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
