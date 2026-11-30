<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Operations;

use App\Enum\FindingSeverity;
use App\Service\Operations\LocaleDataCheck;
use PHPUnit\Framework\TestCase;

/**
 * Ob die Sprachdaten da sind.
 *
 * Ohne sie fällt nichts aus, es wird nur falsch — deshalb sagt es sonst niemand. Die
 * Prüfung fragt nicht nach Paketen, sondern nach dem Ergebnis: Trennt eine Sprache anders
 * als Englisch, muss hier auch etwas anderes herauskommen.
 */
final class LocaleDataCheckTest extends TestCase
{
    public function testAKnownLanguageIsNoFinding(): void
    {
        $reading = (new LocaleDataCheck(['de', 'en']))->inspect();

        self::assertSame(FindingSeverity::Normal, $reading->severity);
        self::assertSame('2/2', $reading->headline);
        self::assertNull($reading->note);
    }

    public function testAnUnknownLanguageIsReportedWithItsName(): void
    {
        // Eine Sprache, die ICU nicht kennt, steht für den Fall, dass Sprachdaten fehlen:
        // Beides sieht von hier aus gleich aus.
        $reading = (new LocaleDataCheck(['de', 'zz']))->inspect();

        self::assertSame(FindingSeverity::Remarkable, $reading->severity);
        self::assertSame('1/2', $reading->headline);
        self::assertSame('operations.locale_data.incomplete', $reading->note);
        self::assertContains('zz', $reading->details);
    }

    /**
     * Englisch ist die Rückfallform. Es als fehlend zu melden hieße, jede Installation zu
     * beanstanden, die nur Englisch spricht.
     */
    public function testEnglishIsNeverMissing(): void
    {
        $reading = (new LocaleDataCheck(['en']))->inspect();

        self::assertSame(FindingSeverity::Normal, $reading->severity);
        self::assertNull($reading->note);
    }
}
