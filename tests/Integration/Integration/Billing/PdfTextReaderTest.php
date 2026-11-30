<?php

declare(strict_types=1);

namespace App\Tests\Integration\Integration\Billing;

use App\Enum\DocumentTextOrigin;
use App\Integration\Billing\PdfTextReader;
use App\Port\Exception\TimeoutException;
use App\Port\Exception\UnexpectedResponseException;
use App\Tests\Support\AdvancingClock;
use App\Tests\Support\SampleBilling;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Das Lesen einer PDF-Datei.
 *
 * Geprüft wird vor allem, was nicht geht: eine zu große Datei, ein Dokument mit zu
 * vielen Seiten, ein Lauf, der zu lange dauert. Jede dieser Grenzen ist der Unterschied
 * zwischen einem abgewiesenen Upload und einem blockierten Arbeiter.
 */
#[CoversClass(PdfTextReader::class)]
final class PdfTextReaderTest extends TestCase
{
    public function testEveryPageComesBackAsItsOwnText(): void
    {
        $path = SampleBilling::file(SampleBilling::firstYear());

        $pages = $this->reader()->pages($path, 30);

        self::assertCount(3, $pages);
        self::assertStringContainsString('Heizkostenabrechnung', $pages[0]);
        self::assertStringContainsString('Grundkosten', $pages[2]);
    }

    public function testOnlyAPdfIsRead(): void
    {
        // Geprüft wird der Anfang der Datei und nicht ihre Endung: Wie eine Datei heißt,
        // sagt nichts darüber, was in ihr steht.
        self::assertTrue($this->reader()->supports(SampleBilling::file(SampleBilling::firstYear())));
        self::assertFalse($this->reader()->supports(__FILE__));
        self::assertFalse($this->reader()->supports(SampleBilling::directory().'/gibt-es-nicht.pdf'));
    }

    public function testTextFromAPdfCountsAsRead(): void
    {
        self::assertSame(DocumentTextOrigin::Read, $this->reader()->origin());
    }

    public function testAMissingFileIsRefused(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        $this->reader()->pages(SampleBilling::directory().'/gibt-es-nicht.pdf', 30);
    }

    public function testAFileBeyondTheSizeLimitIsRefused(): void
    {
        $path = SampleBilling::file(SampleBilling::firstYear());

        $this->expectException(UnexpectedResponseException::class);

        (new PdfTextReader(new MockClock('2026-09-03 10:00:00'), 10, 50))->pages($path, 30);
    }

    public function testADocumentWithTooManyPagesIsRefused(): void
    {
        $path = SampleBilling::file(SampleBilling::firstYear());

        $this->expectException(UnexpectedResponseException::class);

        (new PdfTextReader(new MockClock('2026-09-03 10:00:00'), 20971520, 2))->pages($path, 30);
    }

    public function testSomethingThatIsNoPdfIsRefused(): void
    {
        $path = SampleBilling::directory().'/kein-dokument.pdf';
        file_put_contents($path, 'Nur Text, kein Dokument.');

        $this->expectException(UnexpectedResponseException::class);

        $this->reader()->pages($path, 30);
    }

    public function testAReadThatTakesTooLongIsStopped(): void
    {
        $path = SampleBilling::file(SampleBilling::firstYear());

        // Die Uhr springt bei jedem Blick um zehn Sekunden. Nach der ersten Seite ist die
        // Frist damit überschritten — vorhersagbar und ohne echtes Warten.
        $reader = new PdfTextReader(new AdvancingClock('2026-09-03 10:00:00', 10), 20971520, 50);

        $this->expectException(TimeoutException::class);

        $reader->pages($path, 5);
    }

    private function reader(): PdfTextReader
    {
        // Die Grenzen der Umgebungsdatei: 20 MiB und 50 Seiten.
        return new PdfTextReader(new MockClock('2026-09-03 10:00:00'), 20971520, 50);
    }
}
