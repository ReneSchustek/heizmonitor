<?php

declare(strict_types=1);

namespace App\Tests\Integration\Port;

use App\Enum\DocumentTextOrigin;
use App\Integration\Billing\ImageTextReader;
use App\Port\Exception\UnexpectedResponseException;
use App\Tests\Support\BillingPhoto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Texterkennung einer abfotografierten Abrechnung.
 *
 * Geprüft wird gegen eine nachgebaute Seite. Eine echte Abrechnung nennt Namen,
 * Anschrift und Kundennummer; sie gehört in kein Repository. Die Seite entsteht hier aus
 * Textzeilen, wird als Bild abgelegt und muss danach wieder als Text herauskommen — genau
 * der Weg, den eine Aufnahme aus einer Kamera nimmt.
 *
 * Erkannt ist nicht gelesen. Die Erkennung verwechselt Zeichen; geprüft wird deshalb,
 * dass die tragenden Wörter wiederkommen — nicht, dass jedes Zeichen stimmt.
 */
#[CoversClass(ImageTextReader::class)]
final class ImageTextReaderTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        if (!BillingPhoto::isPossible()) {
            self::markTestSkipped('Ohne Schrift lässt sich keine Aufnahme bauen.');
        }

        if (!$this->reader()->isAvailable()) {
            self::markTestSkipped('Die Texterkennung liegt auf diesem Rechner nicht vor.');
        }

        $this->directory = sys_get_temp_dir().'/heizmonitor-aufnahmen-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testTheTextOfAPhotographComesBack(): void
    {
        $path = $this->photo([
            'Techem Heizkostenabrechnung',
            'Abrechnungszeitraum 01.12.2024 bis 30.11.2025',
            'Gesamtkosten 1.100,75 EUR',
        ]);

        $pages = $this->reader()->pages($path, 120);

        self::assertCount(1, $pages, 'Eine Aufnahme ist eine Seite.');
        self::assertStringContainsString('Techem', $pages[0]);
        self::assertStringContainsString('Abrechnungszeitraum', $pages[0]);
    }

    public function testAPhotographIsRecognisedAndNotRead(): void
    {
        self::assertSame(DocumentTextOrigin::Recognised, $this->reader()->origin());
    }

    public function testOnlyAnImageIsAccepted(): void
    {
        // Geprüft wird der Anfang der Datei und nicht ihre Endung.
        self::assertTrue($this->reader()->supports($this->photo(['Abrechnung'])));
        self::assertFalse($this->reader()->supports(__FILE__));
        self::assertFalse($this->reader()->supports($this->directory.'/gibt-es-nicht.jpg'));
    }

    public function testAnEmptyPhotographIsNoDocument(): void
    {
        // Ein leeres Blatt ist kein Beleg. Es als leeren Text durchzulassen hieße, dem
        // Auswerter ein Dokument ohne eine einzige Angabe vorzulegen.
        $this->expectException(\App\Port\Exception\DocumentWithoutTextException::class);

        $this->reader()->pages($this->photo([' ']), 120);
    }

    public function testAPhotographBeyondTheSizeLimitIsRefused(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        (new ImageTextReader(10))->pages($this->photo(['Abrechnung']), 120);
    }

    /**
     * @param list<string> $lines
     */
    private function photo(array $lines): string
    {
        $path = $this->directory.'/seite-'.bin2hex(random_bytes(4)).'.jpg';
        BillingPhoto::write($path, $lines);

        return $path;
    }

    private function reader(): ImageTextReader
    {
        // Die Grenze der Umgebungsdatei für Aufnahmen: 15 MiB.
        return new ImageTextReader(15728640);
    }
}
