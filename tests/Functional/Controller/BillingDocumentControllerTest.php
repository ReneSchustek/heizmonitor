<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\CostCategory;
use App\Entity\Unit;
use App\Enum\BillingDocumentState;
use App\Enum\BillingField;
use App\Enum\CostKind;
use App\Enum\UserRole;
use App\Repository\BillingDocumentRepository;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Service\BillingDocumentReview;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\SampleBilling;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Abrechnungsdokumente in der Oberfläche.
 *
 * Geprüft wird vor allem der Halt zwischen Lesen und Übernehmen: Nach dem Hochladen steht
 * kein Kostenposten in der Datenbank, und die Schaltfläche zum Übernehmen bleibt gesperrt,
 * solange eine Angabe offen ist.
 *
 * Das Original ist nur über den geschützten Endpunkt erreichbar — und der prüft Rolle
 * und Objekt, bevor er die Datei durchreicht.
 */
final class BillingDocumentControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    protected function tearDown(): void
    {
        SampleBilling::purge($this->archive());
        parent::tearDown();
    }

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('dokumente-betrachter@example.org'));

        $client->request('GET', '/abrechnung/dokumente');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAnEmptyInstallationSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/abrechnung/dokumente');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testADocumentIsUploadedAndReadWithoutBecomingEffective(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();

        $this->upload($client, $unit);

        $documents = $this->documents()->findForProperty($unit->getProperty());
        self::assertCount(1, $documents);
        self::assertSame(BillingDocumentState::Parsed, $documents[0]->getState());

        // Der Nachweis, auf den es ankommt: Hochladen erzeugt keinen einzigen Posten.
        self::assertSame([], $this->service(CostRepository::class)->findAll());
    }

    public function testAForeignDocumentIsRefusedWithAReason(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();

        $this->upload($client, $unit, SampleBilling::foreign(), 'fremd.pdf');
        $crawler = $client->followRedirect();

        self::assertStringContainsString('keinen Auswerter', $crawler->filter('.notice')->text());
        self::assertSame([], $this->documents()->findForProperty($unit->getProperty()));
    }

    public function testAFileThatIsNoPdfIsRefused(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();

        $path = SampleBilling::directory().'/kein-pdf.txt';
        file_put_contents($path, 'Nur Text und kein Dokument.');

        $crawler = $client->request('GET', '/abrechnung/dokumente/neu');
        $form = $crawler->filter('form')->form();
        $form['billing_document_upload[unit]'] = (string) $unit->getId();
        $this->fileFieldOf($form)->upload($path);
        $client->submit($form);

        // Das Formular weist die Datei bereits am Feld ab — die Meldung steht dort, wo
        // jemand sie verursacht hat.
        self::assertSame([], $this->documents()->findForProperty($unit->getProperty()));
    }

    public function testTheOverviewCarriesNoEmbeddedOriginal(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);

        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());

        self::assertResponseIsSuccessful();
        // Kein eingebettetes Original auf der Übersicht: Jeder Rahmen lüde das ganze Dokument.
        self::assertCount(0, $crawler->filter('iframe.review__original'));
        self::assertCount(0, $crawler->filter('.review__value'));
        // Die Reihe führt auf die Übersicht und auf jede Seite mit Angaben.
        self::assertCount(1 + \count($this->pageUrls($document)), $crawler->filter('.subnav__link'));
    }

    public function testAPageShowsItsOriginalBesideItsValues(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);

        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId().'/seite/3');

        self::assertResponseIsSuccessful();
        // Ein Rahmen, und er zeigt die Seite, die man gerade prüft.
        self::assertCount(1, $crawler->filter('iframe.review__original'));
        self::assertStringContainsString('#page=3', (string) $crawler->filter('iframe.review__original')->attr('src'));
        self::assertStringContainsString('Gesamtkosten: 1.100,75 EUR', $crawler->filter('.review')->text());
    }

    public function testAPageWithoutValuesIsNotFound(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);

        $client->request('GET', '/abrechnung/dokumente/'.$document->getId().'/seite/99');

        // Eine leere Maske behauptete, dort sei etwas zu prüfen.
        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAnUnreadValueIsMarkedAsOpen(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);

        $open = 0;

        foreach ($this->pageUrls($document) as $url) {
            $open += $client->request('GET', $url)->filter('.review__value--open')->count();
        }

        self::assertSame(\count($document->getValues()), $open);
    }

    public function testAValueIsConfirmedThroughTheMask(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);
        $value = $document->getValues()[0];

        $crawler = $client->request('GET', $this->pageOf($document, $value));
        $path = '/abrechnung/dokumente/'.$document->getId().'/wert/'.$value->getId().'/gilt';
        $client->submit($crawler->filter('form[action="'.$path.'"]')->form());

        // Frisch aus der Datenbank gelesen: Der Zustand muss dort stehen und nicht nur im
        // Speicher der Anfrage, die ihn gesetzt hat.
        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->documents()->find($document->getId());
        self::assertInstanceOf(BillingDocument::class, $reloaded);
        self::assertTrue($reloaded->getValues()[0]->counts());
    }

    public function testAValueOfAnotherDocumentIsNotFound(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $firstId = (int) $this->uploadedFor($client, $unit, SampleBilling::firstYear())->getId();
        $second = $this->uploadedFor($client, $unit, SampleBilling::secondYear(), 'zweiter.pdf');

        $client->request('POST', \sprintf(
            '/abrechnung/dokumente/%d/wert/%d/gilt',
            $firstId,
            $second->getValues()[0]->getId() ?? 0,
        ));

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testTheAdoptionIsRefusedWhileValuesAreOpen(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $document = $this->uploadedFor($client, $unit, SampleBilling::firstYear(), 'abrechnung.pdf', $period->getId());

        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());

        self::assertCount(1, $crawler->filter('button[disabled]'));
        self::assertStringContainsString('noch Angaben offen', $crawler->filter('.notice--warn')->text());
    }

    public function testAdoptingCreatesTheCostsAndLeadsBackToTheOriginal(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $periodId = (int) $period->getId();
        $this->category($unit, 'Nahwärme Grundpreis', CostKind::Base);
        $this->category($unit, 'Nahwärme Arbeitspreis', CostKind::Consumption);

        $document = $this->uploadedFor($client, $unit, SampleBilling::firstYear(), 'abrechnung.pdf', $periodId);
        $this->confirmEverything($document);

        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());
        $client->submit($crawler->filter('form[action$="/annahme"]')->form());

        self::assertCount(2, $this->service(CostRepository::class)->findAll());

        // Die Herkunftsanzeige der Periode führt zurück bis zur Seite im Original.
        $crawler = $client->request('GET', '/abrechnung/'.$periodId.'/kosten');
        self::assertStringContainsString('Seite 3', $crawler->filter('table')->text());
        self::assertGreaterThan(
            0,
            $crawler->filter('a[href="/abrechnung/dokumente/'.$document->getId().'"]')->count(),
        );
    }

    public function testAValueIsCorrectedThroughTheMask(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);
        $value = $document->getValues()[0];

        $crawler = $client->request('GET', $this->pageOf($document, $value));
        $path = '/abrechnung/dokumente/'.$document->getId().'/wert/'.$value->getId().'/korrektur';
        $client->submit($crawler->filter('form[action="'.$path.'"]')->form(['correction' => '01.01.2025']));

        $crawler = $client->followRedirect();

        self::assertStringContainsString('Korrigiert auf', $crawler->text());
        // Der erkannte Wert steht daneben und ist weiterhin abzulesen.
        self::assertStringContainsString('2024-12-01', $crawler->text());
    }

    public function testACorrectionThatIsNoValueIsReportedAtTheDocument(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);
        $value = $document->getValues()[0];

        $crawler = $client->request('GET', $this->pageOf($document, $value));
        $path = '/abrechnung/dokumente/'.$document->getId().'/wert/'.$value->getId().'/korrektur';
        $client->submit($crawler->filter('form[action="'.$path.'"]')->form(['correction' => 'irgendwann']));

        $crawler = $client->followRedirect();

        self::assertStringContainsString('passt nicht zur Art', $crawler->filter('.notice--error')->text());
    }

    public function testAValueIsDiscardedThroughTheMask(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);
        $value = $document->getValues()[0];

        $crawler = $client->request('GET', $this->pageOf($document, $value));
        $path = '/abrechnung/dokumente/'.$document->getId().'/wert/'.$value->getId().'/verworfen';
        $client->submit($crawler->filter('form[action="'.$path.'"]')->form());

        $crawler = $client->followRedirect();

        self::assertCount(1, $crawler->filter('.review__value--discarded'));
    }

    public function testTheOriginalCanBeReadAgain(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);

        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());
        $client->submit($crawler->filter('form[action$="/erneut-lesen"]')->form());

        $crawler = $client->followRedirect();

        self::assertStringContainsString('erneut gelesen', $crawler->filter('.notice--success')->text());
    }

    public function testAnUnknownFieldCannotBeAdded(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);
        $review = $this->service(BillingDocumentReview::class);

        foreach ($document->getValues() as $value) {
            if (BillingField::AdvancePayments === $value->getField()) {
                $review->discard($value);
            }
        }

        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());
        $form = $crawler->filter('form[action$="/nachtrag"]')->form();
        // Der Feldname kommt aus einem Auswahlfeld; ein anderer als die angebotenen ist
        // keine Eingabe, sondern ein Zugriff an der Maske vorbei.
        $form->setValues(['value' => '1.020,00']);
        $client->request('POST', (string) $form->getUri(), [...$form->getPhpValues(), 'field' => 'gibt_es_nicht']);

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyTheListSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/dokumente');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/abrechnung/dokumente/neu');
        self::assertResponseIsSuccessful();
    }

    public function testTheOriginalIsServedOnlyThroughTheProtectedEndpoint(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);

        $client->request('GET', '/abrechnung/dokumente/'.$document->getId().'/original');

        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $client->getResponse()->headers->get('Content-Type'));
        self::assertSame('nosniff', $client->getResponse()->headers->get('X-Content-Type-Options'));
    }

    public function testAViewerGetsNoOriginal(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);

        $client->loginUser($this->createUser('neugierig@example.org'));
        $client->request('GET', '/abrechnung/dokumente/'.$document->getId().'/original');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAMissingFieldIsHighlightedAndCanBeAdded(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);
        $review = $this->service(BillingDocumentReview::class);

        foreach ($document->getValues() as $value) {
            if (BillingField::AdvancePayments === $value->getField()) {
                $review->discard($value);
            }
        }

        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());
        self::assertCount(1, $crawler->filter('.review__missing'));

        $client->submit($crawler->filter('form[action$="/nachtrag"]')->form([
            'field' => BillingField::AdvancePayments->value,
            'value' => '1.020,00',
        ]));

        $crawler = $client->followRedirect();
        self::assertCount(0, $crawler->filter('.review__missing'));
    }

    public function testARejectedDocumentKeepsItsArchive(): void
    {
        $client = $this->administratorClient();
        $document = $this->uploaded($client);

        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());
        $client->submit($crawler->filter('form[action$="/verwerfen"]')->form());

        $client->request('GET', '/abrechnung/dokumente/'.$document->getId().'/original');
        self::assertResponseIsSuccessful();
    }

    /**
     * Das Feld für die Dateien — als solches, nicht als irgendein Formularfeld.
     *
     * Das Feld nimmt eine Liste von Dateien entgegen; der Test wählt daraus die Stelle
     * aus, an der er hochlädt.
     */
    private function fileFieldOf(Form $form, int $position = 0): FileFormField
    {
        $fields = $form['billing_document_upload[file]'];
        self::assertIsArray($fields);
        self::assertArrayHasKey($position, $fields);

        $field = $fields[$position];
        self::assertInstanceOf(FileFormField::class, $field);

        return $field;
    }

    private function confirmEverything(BillingDocument $document): void
    {
        $review = $this->service(BillingDocumentReview::class);

        foreach ($document->getValues() as $value) {
            $review->confirm($value);
        }
    }

    /**
     * Die Adresse der Seite, auf der ein Wert steht.
     *
     * Die Maske zeigt eine Seite des Originals je Seite; ein Wert wird dort bestätigt,
     * berichtigt oder verworfen, wo er gefunden wurde.
     */
    private function pageOf(BillingDocument $document, BillingDocumentValue $value): string
    {
        $page = $value->getPage();

        return null === $page
            ? '/abrechnung/dokumente/'.$document->getId().'/nachgetragen'
            : '/abrechnung/dokumente/'.$document->getId().'/seite/'.$page;
    }

    /**
     * Jede Seite des Dokuments, auf der Angaben stehen — jede genau einmal.
     *
     * @return list<string>
     */
    private function pageUrls(BillingDocument $document): array
    {
        $urls = [];

        foreach ($document->getValues() as $value) {
            $urls[$this->pageOf($document, $value)] = true;
        }

        return array_keys($urls);
    }

    private function uploaded(KernelBrowser $client): BillingDocument
    {
        return $this->uploadedFor($client, $this->unit(), SampleBilling::firstYear());
    }

    /**
     * @param list<list<string>> $pages
     */
    private function uploadedFor(
        KernelBrowser $client,
        Unit $unit,
        array $pages,
        string $name = 'abrechnung.pdf',
        ?int $period = null,
    ): BillingDocument {
        $this->upload($client, $unit, $pages, $name, $period);

        $documents = $this->documents()->findForProperty($unit->getProperty());

        self::assertNotSame([], $documents, 'Das Dokument wurde nicht aufgenommen.');

        return $documents[0];
    }

    /**
     * @param list<list<string>> $pages
     */
    private function upload(
        KernelBrowser $client,
        Unit $unit,
        ?array $pages = null,
        string $name = 'abrechnung.pdf',
        ?int $period = null,
    ): void {
        $crawler = $client->request('GET', '/abrechnung/dokumente/neu');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form')->form();
        $form['billing_document_upload[unit]'] = (string) $unit->getId();
        $this->fileFieldOf($form)->upload(SampleBilling::file($pages ?? SampleBilling::firstYear(), $name));

        if (null !== $period) {
            $form['billing_document_upload[period]'] = (string) $period;
        }

        $client->submit($form);
    }

    private function period(Unit $unit): BillingPeriod
    {
        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function category(Unit $unit, string $name, CostKind $kind): CostCategory
    {
        $category = new CostCategory($unit->getProperty(), $name, $kind);
        $this->service(CostCategoryRepository::class)->save($category);

        return $category;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function archive(): string
    {
        return static::getContainer()->getParameter('app.billing_document.directory');
    }

    private function documents(): BillingDocumentRepository
    {
        return $this->service(BillingDocumentRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('dokumente-verwalter@example.org', UserRole::Admin));

        return $client;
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
