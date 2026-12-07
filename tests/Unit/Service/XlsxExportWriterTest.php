<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\Export\XlsxExportWriter;
use PHPUnit\Framework\TestCase;

/**
 * Ein frei vergebener Name darf in der Arbeitsmappe keine Formel werden.
 */
final class XlsxExportWriterTest extends TestCase
{
    public function testALeadingEqualsSignStaysText(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');

        (new XlsxExportWriter())->write($path, ['room' => 'Raum'], [['room' => '=1+1']]);

        $archive = new \ZipArchive();
        self::assertTrue($archive->open($path));
        $sheet = (string) $archive->getFromName('xl/worksheets/sheet1.xml');
        $archive->close();
        unlink($path);

        self::assertStringNotContainsString('<f>', $sheet);
    }
}
