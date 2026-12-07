<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\FormatExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Die Darstellung von Zahlen, Temperaturen und Zeitpunkten in der Oberfläche.
 *
 * Gespeichert wird in UTC und angezeigt in der Zeitzone des Kontos; Dezimal- und
 * Tausendertrenner folgen der Sprache. Beides geht in der Ausgabe leicht verloren und fällt
 * erst an einem falschen Tag oder einer falschen Zahl auf.
 */
#[CoversClass(FormatExtension::class)]
final class FormatExtensionTest extends TestCase
{
    public function testWritesATemperatureWithCommaAndUnit(): void
    {
        // Ein geschütztes Leerzeichen: Zahl und Einheit dürfen nie getrennt umbrechen.
        self::assertSame("21,5\u{00A0}°C", $this->extension()->temperature(21.5));
    }

    public function testRoundsATemperatureToTheRequestedPlaces(): void
    {
        self::assertSame("21\u{00A0}°C", $this->extension()->temperature(21.46, 0));
        self::assertSame("21,46\u{00A0}°C", $this->extension()->temperature(21.4551, 2));
    }

    public function testWritesAGermanDecimalNumber(): void
    {
        self::assertSame('1.234,5', $this->extension()->decimal(1234.5));
    }

    public function testAnEnglishLocaleChangesTheSeparators(): void
    {
        self::assertSame('1,234.5', $this->extension('en')->decimal(1234.5));
    }

    public function testShowsTheStoredUtcMomentInTheDisplayTimezone(): void
    {
        // 22:30 UTC ist in Berlin bereits der nächste Tag — genau der Fall, bei dem eine
        // Anzeige ohne Umrechnung den Messwert einem falschen Tag zuordnen würde.
        $moment = new \DateTimeImmutable('2026-08-29 22:30:00', new \DateTimeZone('UTC'));

        self::assertStringContainsString('30.08.2026', $this->extension()->localDate($moment));

        $formatted = $this->extension()->localDateTime($moment);
        self::assertStringContainsString('30.08.2026', $formatted);
        self::assertStringContainsString('00:30', $formatted);
    }

    public function testAnAreaKeepsTheNotationOfTheAccount(): void
    {
        // Sie kommt als Zeichenkette aus der Datenbank; roh ausgegeben stünde in einer
        // deutschen Oberfläche ein englischer Dezimalpunkt.
        self::assertStringContainsString('50,00', $this->extension()->area('50.00'));
        self::assertStringContainsString('m²', $this->extension()->area('50.00'));
        self::assertStringContainsString('1.234,50', $this->extension()->area('1234.5'));
    }

    public function testOffersTheFiltersUnderTheirNames(): void
    {
        $names = array_map(
            static fn (\Twig\TwigFilter $filter): string => $filter->getName(),
            $this->extension()->getFilters(),
        );

        self::assertSame(
            ['temperature', 'decimal', 'local_date', 'local_datetime', 'remaining', 'money', 'quantity', 'area', 'observation_values'],
            $names,
        );
    }

    private function extension(string $locale = 'de', string $timezone = 'Europe/Berlin'): FormatExtension
    {
        // Ohne Token greift die Vorgabe der Anwendung — der Fall auf der Anmeldeseite.
        return new FormatExtension(new LocaleSwitcher($locale, []), new TokenStorage(), new IdentityTranslator(), $timezone);
    }
}
