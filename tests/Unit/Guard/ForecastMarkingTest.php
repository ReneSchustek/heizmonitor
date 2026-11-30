<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Kein Prognosewert ohne Kennzeichnung — über den tatsächlichen Bestand der Vorlagen.
 *
 * Der Grund ist die Zeile, die jemand aus einer Tabelle in ein Schreiben an den Abrechner
 * kopiert: Dort steht dann eine Zahl, die niemand gemessen hat, und sie sieht aus wie eine
 * Ablesung.
 *
 * Zwei Aussagen: In keiner Vorlage steht ein hochgerechneter Wert ohne die Kennzeichnung
 * daneben, und der Prüfer, der das feststellt, funktioniert auch — sonst wäre er eine grüne
 * Zeile ohne Aussage. Der Ausgabeweg der Tabelle wird an der Stelle geprüft, an der er
 * entsteht: in `ForecastControllerTest`.
 */
final class ForecastMarkingTest extends TestCase
{
    #[DataProvider('templates')]
    public function testNoForecastValueIsShownWithoutItsMarker(string $path): void
    {
        $findings = (new ForecastMarkingGuard())->findUnmarkedValues(self::read($path));

        self::assertSame([], $findings, \sprintf("%s\n  %s", $path, implode("\n  ", $findings)));
    }

    public function testTheGuardWouldNoticeAnUnmarkedForecast(): void
    {
        $findings = (new ForecastMarkingGuard())->findUnmarkedValues(
            '<p>{{ forecast.value|quantity }}</p>',
        );

        self::assertNotSame([], $findings);
        self::assertStringContainsString('Prognosewert ohne Kennzeichnung', $findings[0]);
    }

    public function testTheGuardWouldNoticeAnUnmarkedRange(): void
    {
        $findings = (new ForecastMarkingGuard())->findUnmarkedValues(
            "<p>{{ 'forecast.range'|trans({'%from%': range.lowest.value|quantity, '%to%': range.highest.value|quantity}) }}</p>",
        );

        self::assertNotSame([], $findings);
    }

    public function testTheGuardWouldNoticeAnUnmarkedCostForecast(): void
    {
        $findings = (new ForecastMarkingGuard())->findUnmarkedValues('<p>{{ overview.costs.lowest|money }}</p>');

        self::assertNotSame([], $findings);
    }

    public function testAMarkerBesideTheValueIsEnough(): void
    {
        self::assertSame([], (new ForecastMarkingGuard())->findUnmarkedValues(
            "<p>{{ forecast.value|quantity }} <span>{{ 'forecast.marker'|trans }}</span></p>",
        ));
    }

    public function testAMeasuredValueIsNoFinding(): void
    {
        // Der abgerechnete Verbrauch ist keine Prognose. Ein Prüfer, der ihn meldet, wird
        // nach dem dritten Fehlalarm abgeschaltet.
        self::assertSame([], (new ForecastMarkingGuard())->findUnmarkedValues(
            '<td>{{ cell.total|quantity }}</td><dd>{{ billing.costs|money }}</dd>',
        ));
    }

    /**
     * Alle Vorlagen — die Kennzeichnung gilt nicht nur auf der Hochrechnungsseite.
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
