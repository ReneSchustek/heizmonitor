<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Keine geschätzte Zahl ohne Kennzeichnung — über den tatsächlichen Bestand der Vorlagen.
 *
 * Der Grund ist die Zeile, die jemand aus einer Ansicht in ein Schreiben kopiert: Dort
 * steht dann eine Zahl, die niemand gemessen hat, und sie sieht aus wie eine Auswertung.
 *
 * Zwei Aussagen: In keiner Vorlage steht ein geschätzter Wert ohne die Kennzeichnung
 * daneben, und der Prüfer, der das feststellt, funktioniert auch — sonst wäre er eine grüne
 * Zeile ohne Aussage.
 */
final class SimulationMarkingTest extends TestCase
{
    #[DataProvider('templates')]
    public function testNoSimulatedValueIsShownWithoutItsMarker(string $path): void
    {
        $findings = (new SimulationMarkingGuard())->findUnmarkedValues(self::read($path));

        self::assertSame([], $findings, \sprintf("%s\n  %s", $path, implode("\n  ", $findings)));
    }

    public function testTheGuardWouldNoticeAnUnmarkedEstimate(): void
    {
        $findings = (new SimulationMarkingGuard())->findUnmarkedValues(
            "<p>{{ 'simulation.hours'|trans({'%value%': result.changeHours|decimal(0)}) }}</p>",
        );

        self::assertNotSame([], $findings);
        self::assertStringContainsString('Simulationswert ohne Kennzeichnung', $findings[0]);
    }

    public function testTheGuardWouldNoticeAnUnmarkedCostRange(): void
    {
        $findings = (new SimulationMarkingGuard())->findUnmarkedValues(
            "<dd>{{ 'simulation.cost.range'|trans({'%from%': costs.lower|money, '%to%': costs.upper|money}) }}</dd>",
        );

        self::assertNotSame([], $findings);
    }

    public function testAMarkerBesideTheValueIsEnough(): void
    {
        self::assertSame([], (new SimulationMarkingGuard())->findUnmarkedValues(
            "<p>{{ 'simulation.hours'|trans({'%value%': room.changeHours|decimal(0)}) }}"
            ."<span>{{ 'simulation.marker'|trans }}</span></p>",
        ));
    }

    public function testAMeasuredValueIsNoFinding(): void
    {
        // Der Maßstab aus der abgeschlossenen Periode ist gemessen und keine Schätzung. Ein
        // Prüfer, der ihn meldet, wird nach dem dritten Fehlalarm abgeschaltet.
        self::assertSame([], (new SimulationMarkingGuard())->findUnmarkedValues(
            '<dd>{{ costs.basisCosts|money }}</dd><dd>{{ result.degreeDays|decimal(0) }}</dd>',
        ));
    }

    /**
     * Alle Vorlagen — die Kennzeichnung gilt nicht nur auf der Simulationsseite.
     *
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::projectDir().'/templates', \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen(self::projectDir()) + 1));

            yield $relative => [$relative];
        }
    }

    private static function read(string $relative): string
    {
        $content = file_get_contents(self::projectDir().'/'.$relative);

        if (false === $content) {
            throw new \RuntimeException(\sprintf('Vorlage "%s" ist nicht lesbar.', $relative));
        }

        return $content;
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 3);
    }
}
