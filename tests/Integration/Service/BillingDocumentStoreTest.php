<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Unit;
use App\Repository\BillingDocumentRepository;
use App\Service\BillingDocumentStore;
use App\Service\DocumentText;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\SampleBilling;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Das Archiv der hochgeladenen Abrechnungen.
 *
 * Der Name des Absenders wird verworfen. Er ist eine Angabe von außen; als Pfad
 * verwendet, wäre er ein Einfallstor.
 *
 * Geprüft wird der Inhalt. Eine Datei heißt `abrechnung.pdf`, weil jemand sie so genannt
 * hat — ob ein PDF darin steht, sagt allein ihr Anfang.
 */
final class BillingDocumentStoreTest extends KernelTestCase
{
    use CreatesStructure;

    protected function tearDown(): void
    {
        SampleBilling::purge($this->archive());
        parent::tearDown();
    }

    public function testTheStoredNameIsNewlyAssigned(): void
    {
        self::bootKernel();
        $file = SampleBilling::upload(SampleBilling::firstYear(), '../../etc/passwd.pdf');

        $document = $this->store()->archive([$file], $this->unit());
        $page = $document->getPages()[0];

        self::assertStringNotContainsString('/', $page->getStoredName());
        self::assertStringNotContainsString('..', $page->getStoredName());
        // Als Anzeige bleibt nur der Dateiname übrig — der Pfad, den der Absender
        // mitgeschickt hat, überlebt nicht einmal die Anzeige.
        self::assertSame('passwd.pdf', $document->getOriginalName());
        self::assertSame('passwd.pdf', $page->getOriginalName());
        self::assertSame(\dirname($this->store()->pathOf($page)), $this->archive());
    }

    public function testTheChecksumDescribesTheContent(): void
    {
        self::bootKernel();
        $path = SampleBilling::file(SampleBilling::firstYear());
        $expected = hash('sha256', (string) hash_file('sha256', $path));

        $document = $this->store()->archive([SampleBilling::upload(SampleBilling::firstYear())], $this->unit());

        // Die Prüfsumme steht über allen Dateien des Belegs — bei einer Datei ist das die
        // Prüfsumme über ihre Prüfsumme.
        self::assertSame(64, \strlen($document->getChecksum()));
        self::assertSame($expected, $document->getChecksum());
    }

    public function testAFileBeyondTheLimitIsRefused(): void
    {
        self::bootKernel();

        $store = new BillingDocumentStore(
            $this->service(BillingDocumentRepository::class),
            $this->service(DocumentText::class),
            new MockClock('2026-09-03 10:00:00'),
            $this->archive(),
            10,
            10,
            50,
        );

        self::assertSame(
            'billing.document.refused.size',
            $store->refusalFor([SampleBilling::upload(SampleBilling::firstYear())], $this->unit()),
        );
    }

    public function testAnUploadThatDidNotArriveCompletelyIsRefused(): void
    {
        self::bootKernel();

        $file = new UploadedFile(
            SampleBilling::file(SampleBilling::firstYear()),
            'abrechnung.pdf',
            'application/pdf',
            \UPLOAD_ERR_INI_SIZE,
            true,
        );

        // Eine halb angekommene Datei ist keine Datei. Sie zu lesen ergäbe erkannte Werte
        // aus einem Bruchstück — und die sähen aus wie richtige.
        self::assertSame('billing.document.refused.upload', $this->store()->refusalFor([$file], $this->unit()));
    }

    public function testTheExtensionDoesNotMakeItAPdf(): void
    {
        self::bootKernel();

        self::assertSame(
            'billing.document.refused.type',
            $this->store()->refusalFor([SampleBilling::notAPdf()], $this->unit()),
        );
    }

    public function testAProperDocumentIsAccepted(): void
    {
        self::bootKernel();

        self::assertNull(
            $this->store()->refusalFor([SampleBilling::upload(SampleBilling::firstYear())], $this->unit()),
        );
    }

    public function testAnArchivedFileIsFoundAndCanBeDiscarded(): void
    {
        self::bootKernel();
        $store = $this->store();

        $document = $store->archive([SampleBilling::upload(SampleBilling::firstYear())], $this->unit());

        self::assertTrue($store->has($document));

        $store->discard($document);

        self::assertFalse($store->has($document));
        // Zweimal wegräumen ist kein Fehler: Der Zustand danach ist derselbe.
        $store->discard($document);
        self::assertFalse($store->has($document));
    }

    public function testTheUploadTimeComesFromTheClock(): void
    {
        self::bootKernel();

        $document = $this->store()->archive([SampleBilling::upload(SampleBilling::firstYear())], $this->unit());

        self::assertSame(
            $this->service(ClockInterface::class)->now()->format('Y-m-d'),
            $document->getUploadedAt()->format('Y-m-d'),
        );
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function archive(): string
    {
        return static::getContainer()->getParameter('app.billing_document.directory');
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
