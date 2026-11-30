<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\BillingFieldKind;
use App\Service\GermanNotation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Deutsche Schreibweisen in eine maschinenlesbare Form.
 *
 * Der Punkt ist der gefährliche Teil. `1.100,75` sind elfhundert Euro, `1.100` wäre
 * ohne weiteren Hinweis zweideutig — und ein um den Faktor tausend verschobener Betrag
 * fällt in einer Abrechnung erst auf, wenn jemand nachrechnet.
 */
#[CoversClass(GermanNotation::class)]
final class GermanNotationTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testAnAmountLosesItsThousandsDot(string $raw, ?string $expected): void
    {
        self::assertSame($expected, (new GermanNotation())->interpret($raw, BillingFieldKind::Money));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function amounts(): iterable
    {
        yield 'mit Tausenderpunkt' => ['1.100,75', '1100.75'];
        yield 'ohne Tausenderpunkt' => ['688,20', '688.20'];
        yield 'ganze Zahl' => ['900', '900'];
        yield 'negativ' => ['-80,75', '-80.75'];
        yield 'mit Leerzeichen' => [' 1.020,00 ', '1020.00'];
        yield 'kein Betrag' => ['achtzig Euro', null];
        yield 'leer' => ['   ', null];
    }

    #[DataProvider('dates')]
    public function testADateBecomesItsIsoForm(string $raw, ?string $expected): void
    {
        self::assertSame($expected, (new GermanNotation())->interpret($raw, BillingFieldKind::Date));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function dates(): iterable
    {
        yield 'Jahresbeginn' => ['01.12.2024', '2024-12-01'];
        yield 'Jahresende' => ['30.11.2025', '2025-11-30'];
        yield 'Schalttag' => ['29.02.2024', '2024-02-29'];
        yield 'Schalttag ohne Schaltjahr' => ['29.02.2025', null];
        yield 'kein Datum' => ['30. November', null];
        yield 'anderes Format' => ['2025-11-30', null];
    }

    public function testANumberKeepsItsDecimals(): void
    {
        $notation = new GermanNotation();

        self::assertSame('412.0', $notation->interpret('412,0', BillingFieldKind::Number));
        self::assertSame('42.300', $notation->interpret('42,300', BillingFieldKind::Number));
        self::assertSame('1500', $notation->interpret('1500', BillingFieldKind::Number));
    }

    public function testATextIsOnlyTrimmed(): void
    {
        self::assertSame(
            '70 % nach Verbrauch, 30 % nach Wohnfläche',
            (new GermanNotation())->interpret('  70 % nach Verbrauch, 30 % nach Wohnfläche  ', BillingFieldKind::Text),
        );
    }

    public function testAnAmbiguousDotIsNotInterpreted(): void
    {
        // `42.300` kann Tausender oder Dezimaltrenner sein. Zweideutig heißt hier: nicht
        // gedeutet — eine geratene Deutung wäre in der Hälfte der Fälle falsch.
        self::assertNull((new GermanNotation())->interpret('42.300', BillingFieldKind::Number));
    }
}
