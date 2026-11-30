<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\Unit;
use App\Enum\BillingDocumentState;
use App\Enum\BillingField;
use App\Enum\DocumentTextOrigin;
use App\Integration\Billing\ImageTextReader;
use App\Port\Dto\ParsedValue;
use App\Port\Exception\UnexpectedResponseException;
use App\Repository\BillingDocumentRepository;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostRepository;
use App\Service\BillingDocumentParsers;
use App\Service\BillingDocumentStore;
use App\Service\BillingImportService;
use App\Service\DocumentText;
use App\Tests\Support\BillingPhoto;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\SampleBilling;
use App\Tests\Support\StubBillingParser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Das Aufnehmen einer Abrechnung.
 *
 * Nach dem Hochladen ist nichts wirksam. Der Beleg, an dem sich das prüfen lässt: Nach
 * dem Import steht kein einziger Kostenposten in der Datenbank.
 *
 * Ein fremdes Dokument wird abgewiesen, nicht geraten — und es bleibt danach weder ein
 * Datensatz noch eine Datei zurück.
 */
final class BillingImportServiceTest extends KernelTestCase
{
    use CreatesStructure;

    protected function tearDown(): void
    {
        SampleBilling::purge($this->archive());
        parent::tearDown();
    }

    public function testADocumentIsArchivedAndRead(): void
    {
        self::bootKernel();
        $unit = $this->unit();

        $outcome = $this->import()->import([SampleBilling::upload(SampleBilling::firstYear())], $unit, null, null);

        self::assertFalse($outcome->isRefused());
        $document = $outcome->document;
        self::assertNotNull($document);
        self::assertSame(BillingDocumentState::Parsed, $document->getState());
        self::assertSame('Techem', $document->getParserName());
        self::assertSame('abrechnung.pdf', $document->getOriginalName());
        self::assertNotSame('abrechnung.pdf', $document->getPages()[0]->getStoredName());
        self::assertSame(1, $document->countPages());
        self::assertTrue($this->store()->has($document));
    }

    public function testSeveralPhotographsBecomeOneDocumentWithOnePagePerPhotograph(): void
    {
        if (!BillingPhoto::isPossible() || !$this->recognitionIsAvailable()) {
            self::markTestSkipped('Ohne Schrift und Texterkennung lässt sich keine Aufnahme prüfen.');
        }

        self::bootKernel();

        $outcome = $this->import()->import(
            [
                $this->photographOf(['Techem Heizkostenabrechnung', 'Abrechnungszeitraum 01.12.2024 bis 30.11.2025'], 'seite-1.jpg'),
                $this->photographOf(['Gesamtkosten: 1.100,75 EUR'], 'seite-2.jpg'),
            ],
            $this->unit(),
            null,
            null,
        );

        $document = $outcome->document;
        self::assertNotNull($document, (string) $outcome->refusal);

        // Zwei Aufnahmen, ein Beleg, zwei Seiten — und jede Seite ihre eigene Datei.
        self::assertSame(2, $document->countPages());
        self::assertTrue($document->isPagePerFile());
        self::assertSame('seite-2.jpg', $document->getPages()[1]->getOriginalName());

        $values = $document->getValues();
        self::assertNotSame([], $values, 'Aus der Erkennung ist kein Wert entstanden.');

        foreach ($values as $value) {
            // Erkannt ist nicht gelesen: Wer das am Wert nicht sieht, hält eine Vermutung
            // für eine Ablesung.
            self::assertSame(DocumentTextOrigin::Recognised, $value->getOrigin());
            self::assertTrue($value->isRecognised());
        }
    }

    public function testNothingBecomesEffectiveByUploading(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->period($unit);

        $this->import()->import([SampleBilling::upload(SampleBilling::firstYear())], $unit, null, null);

        // Der eigentliche Nachweis: Gelesen ist nicht übernommen.
        self::assertSame([], $this->service(CostRepository::class)->findAll());
    }

    public function testTheDetectedPeriodIsHeldAtTheDocument(): void
    {
        self::bootKernel();

        $document = $this->importFirstYear();

        self::assertSame('2024-12-01', $document->getDetectedStart()?->format('Y-m-d'));
        self::assertSame('2025-11-30', $document->getDetectedEnd()?->format('Y-m-d'));
    }

    public function testEveryValueCarriesItsPageAndItsOriginalText(): void
    {
        self::bootKernel();

        foreach ($this->importFirstYear()->getValues() as $value) {
            self::assertNotNull($value->getPage(), $value->getField()->value.' trägt keine Seite.');
            self::assertNotNull($value->getRawText(), $value->getField()->value.' trägt keinen Rohtext.');
            self::assertFalse($value->counts(), $value->getField()->value.' gilt ungeprüft.');
        }
    }

    public function testTheSecondYearIsReadAsWell(): void
    {
        self::bootKernel();

        $outcome = $this->import()->import(
            [SampleBilling::upload(SampleBilling::secondYear(), 'zweiter-jahrgang.pdf')],
            $this->unit(),
            null,
            null,
        );

        $document = $outcome->document;
        self::assertNotNull($document);
        self::assertSame('2025-12-01', $document->getDetectedStart()?->format('Y-m-d'));
        self::assertSame('1110.50', $this->detectedValueOf($document->getValues(), BillingField::TotalCosts));
    }

    public function testAScanWithoutTextSaysWhatIsMissing(): void
    {
        // Hieße die Meldung „Kein Auswerter", ginge der Benutzer zum Abrechner, obwohl der
        // Fehler beim Scanner liegt. Nur die Meldung über den fehlenden Text sagt ihm das.
        self::bootKernel();

        $outcome = $this->import()->import(
            [SampleBilling::upload(SampleBilling::scan(), 'scan.pdf')],
            $this->unit(),
            null,
            null,
        );

        self::assertTrue($outcome->isRefused());
        self::assertSame('billing.document.refused.no_text', $outcome->refusal);
        self::assertNull($outcome->document);
        self::assertSame([], glob($this->archive().\DIRECTORY_SEPARATOR.'*') ?: []);
    }

    public function testABlankCoverPageIsNoScan(): void
    {
        // Eine leere Seite ist eine leere Seite. Erst wenn keine Seite ein Zeichen trägt,
        // ist es ein Bild.
        self::bootKernel();

        $outcome = $this->import()->import(
            [SampleBilling::upload(SampleBilling::withBlankCover(), 'mit-deckblatt.pdf')],
            $this->unit(),
            null,
            null,
        );

        self::assertFalse($outcome->isRefused());
        self::assertNotNull($outcome->document);
    }

    public function testAForeignDocumentIsRefusedAndLeavesNothingBehind(): void
    {
        self::bootKernel();

        $outcome = $this->import()->import(
            [SampleBilling::upload(SampleBilling::foreign(), 'fremd.pdf')],
            $this->unit(),
            null,
            null,
        );

        self::assertTrue($outcome->isRefused());
        self::assertSame('billing.document.refused.unknown_vendor', $outcome->refusal);
        self::assertNull($outcome->document);
        // Aus der Datei ist kein Beleg geworden — sie bleibt auch nicht liegen.
        self::assertSame([], glob($this->archive().\DIRECTORY_SEPARATOR.'*') ?: []);
    }

    public function testSomethingThatIsNoPdfIsRefused(): void
    {
        self::bootKernel();

        $outcome = $this->import()->import([SampleBilling::notAPdf()], $this->unit(), null, null);

        self::assertSame('billing.document.refused.type', $outcome->refusal);
    }

    public function testTheSameFileIsNotTakenTwice(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $pages = SampleBilling::firstYear();
        $path = SampleBilling::file($pages);

        $this->import()->import([$this->uploadOf($path)], $unit, null, null);
        $second = $this->import()->import([$this->uploadOf(SampleBilling::file($pages))], $unit, null, null);

        self::assertSame('billing.document.refused.duplicate', $second->refusal);
    }

    public function testTheSameFileMayBelongToAnotherUnit(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $pages = SampleBilling::firstYear();

        $first = $this->import()->import(
            [$this->uploadOf(SampleBilling::file($pages))],
            $this->createUnit($property, 'Wohnung oben'),
            null,
            null,
        );
        $second = $this->import()->import(
            [$this->uploadOf(SampleBilling::file($pages))],
            $this->createUnit($property, 'Wohnung unten'),
            null,
            null,
        );

        self::assertFalse($first->isRefused());
        self::assertFalse($second->isRefused());
    }

    public function testAnArchivedDocumentCanBeReadAgain(): void
    {
        self::bootKernel();
        $document = $this->importFirstYear();
        $before = \count($document->getValues());

        $outcome = $this->import()->reread($document);

        self::assertFalse($outcome->isRefused());
        // Erneut lesen ersetzt die Werte, es verdoppelt sie nicht.
        self::assertCount($before, $document->getValues());
    }

    public function testAnAdoptedDocumentIsNotReadAgain(): void
    {
        self::bootKernel();
        $document = $this->importFirstYear();
        $document->adopt($this->service(ClockInterface::class)->now(), null);

        $outcome = $this->import()->reread($document);

        self::assertSame('billing.document.refused.adopted', $outcome->refusal);
    }

    public function testAValueWithoutAKnownFieldIsDroppedAndReported(): void
    {
        self::bootKernel();
        $logger = new RecordingLogger();
        $import = $this->importWith(
            new StubBillingParser([
                new ParsedValue('gibt_es_nicht', '1', 'abrechnung.pdf', 1, 'Zeile', null, 1),
                new ParsedValue(BillingField::TotalCosts->value, '1100.75', 'abrechnung.pdf', 1, 'Zeile', null, 1),
            ]),
            $logger,
        );

        $outcome = $import->import([SampleBilling::upload(SampleBilling::firstYear())], $this->unit(), null, null);

        self::assertNotNull($outcome->document);
        self::assertCount(1, $outcome->document->getValues());
        // Stillschweigend verschwinden darf nichts: Der übergangene Schlüssel steht im
        // Protokoll, sonst fiele eine geänderte Schnittstelle niemandem auf.
        self::assertStringContainsString('unknown_field', $logger->everythingWritten());
    }

    public function testAValueWithoutAPageIsDroppedAndReported(): void
    {
        self::bootKernel();
        $logger = new RecordingLogger();
        $import = $this->importWith(
            new StubBillingParser([new ParsedValue(BillingField::TotalCosts->value, '1100.75', 'abrechnung.pdf')]),
            $logger,
        );

        $outcome = $import->import([SampleBilling::upload(SampleBilling::firstYear())], $this->unit(), null, null);

        self::assertNotNull($outcome->document);
        self::assertSame([], $outcome->document->getValues());
        self::assertStringContainsString('no_page', $logger->everythingWritten());
    }

    public function testADocumentThatCannotBeReadIsRefusedAndLeavesNothingBehind(): void
    {
        self::bootKernel();
        $import = $this->importWith(
            new StubBillingParser(failure: new UnexpectedResponseException('Die Datei ist beschädigt.')),
            new RecordingLogger(),
        );

        $outcome = $import->import([SampleBilling::upload(SampleBilling::firstYear())], $this->unit(), null, null);

        self::assertSame('billing.document.refused.unreadable', $outcome->refusal);
        self::assertSame([], glob($this->archive().\DIRECTORY_SEPARATOR.'*') ?: []);
    }

    public function testAnAlreadyArchivedDocumentKeepsItsOriginalWhenTheSecondReadFails(): void
    {
        self::bootKernel();
        $document = $this->importFirstYear();
        $import = $this->importWith(
            new StubBillingParser(failure: new UnexpectedResponseException('Die Datei ist beschädigt.')),
            new RecordingLogger(),
        );

        $outcome = $import->reread($document);

        self::assertSame('billing.document.refused.unreadable', $outcome->refusal);
        // Das Original bleibt: Es ist der Beleg der Posten, die an ihm hängen könnten.
        self::assertTrue($this->store()->has($document));
        // Und die bisherigen Werte stehen noch da — geräumt wird erst nach dem Lesen.
        self::assertNotSame([], $document->getValues());
    }

    public function testAFileThatCannotBeStoredIsRefusedInsteadOfBreaking(): void
    {
        self::bootKernel();
        // Ein Archiv, das keines ist: An dieser Stelle liegt eine Datei, kein Verzeichnis.
        $blocked = $this->archive().\DIRECTORY_SEPARATOR.'kein-verzeichnis';
        file_put_contents($blocked, 'belegt');

        // Die Grenzen sind die der Umgebungsdatei: 20 und 15 MiB, 50 Seiten, 30 und 120 Sekunden.
        $import = new BillingImportService(
            new BillingDocumentStore(
                $this->service(BillingDocumentRepository::class),
                $this->service(DocumentText::class),
                $this->service(ClockInterface::class),
                $blocked,
                20971520,
                15728640,
                50,
            ),
            new BillingDocumentParsers([new StubBillingParser()]),
            $this->service(DocumentText::class),
            $this->service(BillingDocumentRepository::class),
            new RecordingLogger(),
            30,
            120,
        );

        $outcome = $import->import([SampleBilling::upload(SampleBilling::firstYear())], $this->unit(), null, null);

        self::assertSame('billing.document.refused.storage', $outcome->refusal);
    }

    public function testADocumentWithoutAResponsibleParserIsNotReadAgainEither(): void
    {
        self::bootKernel();
        $document = $this->importFirstYear();

        $import = $this->importWith(new StubBillingParser(supports: false), new RecordingLogger());
        $outcome = $import->reread($document);

        self::assertSame('billing.document.refused.unknown_vendor', $outcome->refusal);
        // Auch hier bleibt das Original liegen: Es ist bereits ein Beleg.
        self::assertTrue($this->store()->has($document));
    }

    private function importWith(StubBillingParser $parser, RecordingLogger $logger): BillingImportService
    {
        return new BillingImportService(
            $this->store(),
            new BillingDocumentParsers([$parser]),
            $this->service(DocumentText::class),
            $this->service(BillingDocumentRepository::class),
            $logger,
            30,
            120,
        );
    }

    /**
     * @param list<BillingDocumentValue> $values
     */
    private function detectedValueOf(array $values, BillingField $field): ?string
    {
        foreach ($values as $value) {
            if ($value->getField() === $field) {
                return $value->getDetectedValue();
            }
        }

        return null;
    }

    private function importFirstYear(): BillingDocument
    {
        $outcome = $this->import()->import([SampleBilling::upload(SampleBilling::firstYear())], $this->unit(), null, null);
        $document = $outcome->document;

        self::assertNotNull($document, (string) $outcome->refusal);

        return $document;
    }

    private function uploadOf(string $path): UploadedFile
    {
        return new UploadedFile($path, 'abrechnung.pdf', 'application/pdf', null, true);
    }

    private function period(Unit $unit): BillingPeriod
    {
        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2025-11-30', new \DateTimeZone('UTC')),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function archive(): string
    {
        return static::getContainer()->getParameter('app.billing_document.directory');
    }

    /**
     * Eine Aufnahme, wie sie aus einer Kamera käme — als hochgeladene Datei.
     *
     * @param list<string> $lines
     */
    private function photographOf(array $lines, string $name): UploadedFile
    {
        $path = sys_get_temp_dir().'/heizmonitor-aufnahme-'.bin2hex(random_bytes(4)).'.jpg';
        BillingPhoto::write($path, $lines);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    private function recognitionIsAvailable(): bool
    {
        return $this->service(ImageTextReader::class)->isAvailable();
    }

    private function import(): BillingImportService
    {
        return $this->service(BillingImportService::class);
    }

    private function store(): BillingDocumentStore
    {
        return $this->service(BillingDocumentStore::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
