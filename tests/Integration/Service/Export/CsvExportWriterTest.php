<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Export;

use App\Service\Export\CsvExportWriter;
use App\Service\Export\GermanValue;
use PHPUnit\Framework\TestCase;

/**
 * Eine Zelle, die wie eine Formel beginnt, wird in der Tabellenkalkulation nicht ausgerechnet.
 *
 * Integration statt Unit: Der Schreiber schreibt eine Datei, und genau deren Inhalt ist die
 * Aussage.
 */
final class CsvExportWriterTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/heizmonitor-csv-'.bin2hex(random_bytes(6)).'.csv';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testANameThatLooksLikeAFormulaBecomesText(): void
    {
        $content = $this->written([
            ['room' => '=HYPERLINK("http://example.org","Bad")'],
            ['room' => '+49 Keller'],
            ['room' => '@Dachboden'],
            ['room' => '-Flur'],
        ]);

        self::assertStringContainsString("'=HYPERLINK", $content);
        self::assertStringContainsString("'+49 Keller", $content);
        self::assertStringContainsString("'@Dachboden", $content);
        self::assertStringContainsString("'-Flur", $content);
    }

    public function testANegativeNumberStaysANumber(): void
    {
        // Ein Minus vor einer Zahl ist keine Formel. Mit Hochkomma ließe sich damit nicht rechnen.
        $content = $this->written([['room' => -5.25], ['room' => '-3']]);

        self::assertStringContainsString("\n-5,25\n", $content);
        self::assertStringContainsString("\n-3\n", $content);
        self::assertStringNotContainsString("'-", $content);
    }

    public function testAnOrdinaryNameIsLeftAlone(): void
    {
        self::assertStringContainsString("\nKüche\n", $this->written([['room' => 'Küche']]));
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function written(array $rows): string
    {
        (new CsvExportWriter(new GermanValue()))->write($this->path, ['room' => 'Raum'], $rows);

        return (string) file_get_contents($this->path);
    }
}
