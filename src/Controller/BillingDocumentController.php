<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\Unit;
use App\Enum\BillingField;
use App\Form\BillingDocumentUploadType;
use App\Repository\BillingDocumentRepository;
use App\Service\BillingDocumentAdoption;
use App\Service\BillingDocumentReview;
use App\Service\BillingDocumentStore;
use App\Service\BillingImportService;
use App\Service\PropertyContext;
use App\ValueObject\ReviewPage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Abrechnungsdokumente: hochladen, prüfen, übernehmen.
 *
 * Zwischen Lesen und Übernehmen steht ein Mensch. Nach dem Hochladen liegen erkannte
 * Werte vor und sonst nichts; erst die Prüfmaske und die Übernahme lassen daraus Posten
 * entstehen. Diese Reihenfolge steht nicht in der Oberfläche, sondern im Zustand des
 * Dokuments — eine Abkürzung über die Adresszeile gibt es deshalb nicht.
 *
 * Das Original wird nicht ausgeliefert, sondern durchgereicht. Es liegt außerhalb des
 * Web-Wurzelverzeichnisses; erreichbar ist es nur über diesen Endpunkt, und der prüft
 * vorher Rolle und Objekt.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/dokumente')]
final class BillingDocumentController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use KnowsTheUser;

    public function __construct(
        private readonly BillingDocumentRepository $documents,
        private readonly BillingDocumentReview $review,
        private readonly PropertyContext $context,
    ) {
    }

    #[Route('', name: 'billing_documents', methods: ['GET'])]
    public function index(): Response
    {
        $property = $this->context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'billing.document.title']);
        }

        return $this->render('billing/documents.html.twig', [
            'property' => $property,
            'documents' => $this->documents->findForProperty($property),
        ]);
    }

    #[Route('/neu', name: 'billing_document_new', methods: ['GET', 'POST'])]
    public function upload(Request $request, BillingImportService $import): Response
    {
        $property = $this->context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'billing.document.title']);
        }

        $form = $this->createForm(BillingDocumentUploadType::class, null, ['property' => $property]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{unit: Unit, period: ?BillingPeriod} $data */
            $data = $form->getData();
            $files = $form->get('file')->getData();
            \assert(\is_array($files));

            // Die Reihenfolge ist die der Dateinamen: Eine Kamera zählt hoch, und wer
            // neunzehn Aufnahmen auswählt, bekommt sie in der Reihenfolge des Fensters —
            // nicht in der Reihenfolge seiner Abrechnung.
            usort($files, static fn (UploadedFile $left, UploadedFile $right): int => strnatcasecmp(
                $left->getClientOriginalName(),
                $right->getClientOriginalName(),
            ));

            $outcome = $import->import($files, $data['unit'], $data['period'], $this->actor());

            if ($outcome->isRefused()) {
                $this->addFlash('error', (string) $outcome->refusal);

                return $this->redirectToRoute('billing_document_new');
            }

            $this->addFlash('success', 'billing.document.imported');

            return $this->redirectToRoute('billing_document_show', ['id' => $outcome->document?->getId()]);
        }

        return $this->render('billing/document-upload.html.twig', [
            'property' => $property,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'billing_document_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(BillingDocument $document, BillingDocumentAdoption $adoption): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);

        return $this->render('billing/document-review.html.twig', [
            'document' => $document,
            'pages' => $this->review->pagesOf($document),
            'summary' => $this->review->summaryOf($document),
            'refusal' => $adoption->refusalFor($document),
            'addable' => BillingField::cases(),
        ]);
    }

    /**
     * Eine Seite des Originals mit ihren Angaben.
     *
     * Eine Seite je Seite. Alle auf einmal hieße: bei einer sechsseitigen Abrechnung
     * sechs eingebettete Rahmen, von denen jeder das ganze Dokument lädt — und ein Rahmen,
     * der auf Seite vier springt, während man Seite eins prüft, hilft niemandem.
     */
    #[Route('/{id}/seite/{page}', name: 'billing_document_page', requirements: ['id' => '\\d+', 'page' => '\\d+'], methods: ['GET'])]
    public function page(BillingDocument $document, int $page): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);

        return $this->renderPage($document, $this->pageOrNotFound($document, $page));
    }

    /**
     * Die Angaben, die jemand von Hand nachgetragen hat. Sie stehen in keinem Original,
     * und das soll man ihnen ansehen — deshalb ein eigener Weg und keine Seite null.
     */
    #[Route('/{id}/nachgetragen', name: 'billing_document_added', requirements: ['id' => '\\d+'], methods: ['GET'])]
    public function added(BillingDocument $document): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);

        return $this->renderPage($document, $this->pageOrNotFound($document, null));
    }

    /**
     * Reicht das Original durch.
     *
     * Die Datei liegt nicht im Web-Wurzelverzeichnis; hier wird sie gelesen und
     * ausgeliefert, nachdem Rolle und Objekt geprüft sind.
     */
    #[Route('/{id}/original/{position}', name: 'billing_document_file', requirements: ['id' => '\d+', 'position' => '\d+'], methods: ['GET'])]
    public function original(BillingDocument $document, BillingDocumentStore $store, int $position = 1): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);

        $page = $document->getPages()[$position - 1] ?? null;

        if (null === $page || !$store->has($document)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($store->pathOf($page));
        // `nosniff`: Der Browser soll die Datei als das nehmen, was sie ist, und nicht raten.
        // Welcher Typ das ist, sagt die Datei selbst, denn ein Beleg kann aus Aufnahmen bestehen.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $page->getStoredName());

        return $response;
    }

    #[Route('/{id}/wert/{value}/gilt', name: 'billing_document_value_confirm', requirements: ['id' => '\d+', 'value' => '\d+'], methods: ['POST'])]
    public function confirmValue(Request $request, BillingDocument $document, BillingDocumentValue $value): Response
    {
        $this->assertValue($document, $value);
        $this->assertCsrfToken($request, 'billing_document_value');

        $refusal = $this->review->confirm($value);
        $this->addFlash(null === $refusal ? 'success' : 'error', $refusal ?? 'billing.document.value.confirmed');

        return $this->backToValue($document, $value);
    }

    #[Route('/{id}/wert/{value}/korrektur', name: 'billing_document_value_correct', requirements: ['id' => '\d+', 'value' => '\d+'], methods: ['POST'])]
    public function correctValue(Request $request, BillingDocument $document, BillingDocumentValue $value): Response
    {
        $this->assertValue($document, $value);
        $this->assertCsrfToken($request, 'billing_document_value');

        $refusal = $this->review->correct($value, $request->request->getString('correction'), $this->actor());

        $this->addFlash(
            null === $refusal ? 'success' : 'error',
            $refusal ?? 'billing.document.value.corrected',
        );

        return $this->backToValue($document, $value);
    }

    #[Route('/{id}/wert/{value}/verworfen', name: 'billing_document_value_discard', requirements: ['id' => '\d+', 'value' => '\d+'], methods: ['POST'])]
    public function discardValue(Request $request, BillingDocument $document, BillingDocumentValue $value): Response
    {
        $this->assertValue($document, $value);
        $this->assertCsrfToken($request, 'billing_document_value');

        $refusal = $this->review->discard($value);
        $this->addFlash(null === $refusal ? 'success' : 'error', $refusal ?? 'billing.document.value.discarded');

        return $this->backToValue($document, $value);
    }

    /**
     * Trägt eine nicht erkannte Pflichtangabe von Hand nach.
     */
    #[Route('/{id}/nachtrag', name: 'billing_document_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addValue(Request $request, BillingDocument $document): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);
        $this->assertCsrfToken($request, 'billing_document_add');

        $field = BillingField::tryFrom($request->request->getString('field'));

        if (!$field instanceof BillingField) {
            throw $this->createNotFoundException();
        }

        $refusal = $this->review->add($document, $field, $request->request->getString('value'), $this->actor());

        $this->addFlash(
            null === $refusal ? 'success' : 'error',
            $refusal ?? 'billing.document.value.added',
        );

        return $this->redirectToRoute('billing_document_added', ['id' => $document->getId()]);
    }

    /**
     * Erst hier entstehen Posten. Vorher ist nichts wirksam.
     */
    #[Route('/{id}/annahme', name: 'billing_document_adopt', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function adopt(Request $request, BillingDocument $document, BillingDocumentAdoption $adoption): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);
        $this->assertCsrfToken($request, 'billing_document_adopt');

        $refusal = $adoption->refusalFor($document);

        if (null !== $refusal) {
            $this->addFlash('error', $refusal);

            return $this->backTo($document);
        }

        $report = $adoption->adopt($document, $this->actor());

        // Ein Teilerfolg wird als Teilerfolg gemeldet: Wofür keine Kostenart bereitstand,
        // ist kein Posten entstanden, und das gehört gesagt.
        $this->addFlash('success', 'billing.document.adopted');

        if (!$report->isComplete()) {
            $this->addFlash('error', 'billing.document.without_category');
        }

        return $this->backTo($document);
    }

    #[Route('/{id}/verwerfen', name: 'billing_document_reject', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reject(Request $request, BillingDocument $document): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);
        $this->assertCsrfToken($request, 'billing_document_reject');

        $refusal = $this->review->reject($document);

        $this->addFlash(
            null === $refusal ? 'success' : 'error',
            $refusal ?? 'billing.document.rejected',
        );

        return $this->backTo($document);
    }

    /**
     * Entfernt ein Dokument samt Original.
     *
     * Ein übernommenes bleibt: An ihm hängen Posten, die sonst ihre Fundstelle verlören.
     * Alles andere darf verschwinden — eine versehentlich hochgeladene Datei nennt Namen,
     * Anschrift und Verbrauch eines Haushalts.
     */
    #[Route('/{id}/entfernen', name: 'billing_document_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, BillingDocument $document): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);
        $this->assertCsrfToken($request, 'billing_document_remove');

        $refusal = $this->review->remove($document);

        if (null !== $refusal) {
            $this->addFlash('error', $refusal);

            return $this->backTo($document);
        }

        $this->addFlash('success', 'billing.document.removed');

        return $this->redirectToRoute('billing_documents');
    }

    /**
     * Liest das archivierte Original noch einmal — etwa, wenn der Auswerter inzwischen
     * einen weiteren Jahrgang kennt.
     */
    #[Route('/{id}/erneut-lesen', name: 'billing_document_reread', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reread(Request $request, BillingDocument $document, BillingImportService $import): Response
    {
        $this->assertProperty($document->getProperty(), $this->context);
        $this->assertCsrfToken($request, 'billing_document_reread');

        $outcome = $import->reread($document);

        $this->addFlash(
            $outcome->isRefused() ? 'error' : 'success',
            $outcome->refusal ?? 'billing.document.reread',
        );

        return $this->backTo($document);
    }

    /**
     * Der Nachweis, dass dieser Wert zu diesem Dokument und dieses zum gewählten Objekt
     * gehört. Ohne ihn genügte eine geratene Kennung, um einen fremden Wert zu ändern.
     */
    private function assertValue(BillingDocument $document, BillingDocumentValue $value): void
    {
        $this->assertProperty($document->getProperty(), $this->context);

        if ($value->getDocument()->getId() !== $document->getId()) {
            throw $this->createNotFoundException();
        }
    }

    private function renderPage(BillingDocument $document, ReviewPage $reviewPage): Response
    {
        return $this->render('billing/document-page.html.twig', [
            'document' => $document,
            'pages' => $this->review->pagesOf($document),
            'reviewPage' => $reviewPage,
            // Ein PDF trägt alle Seiten in einer Datei und wird an die Stelle gesprungen;
            // eine abfotografierte Abrechnung hat je Seite eine eigene Datei und braucht
            // keinen Sprung.
            'fragment' => $document->isPagePerFile() || null === $reviewPage->page
                ? ''
                : '#page='.$reviewPage->page,
        ]);
    }

    /**
     * Eine Seitenzahl ohne gefundene Angabe gibt es nicht. Sie führte auf eine Maske ohne
     * Inhalt und behauptete, dort sei etwas zu prüfen.
     */
    private function pageOrNotFound(BillingDocument $document, ?int $page): ReviewPage
    {
        foreach ($this->review->pagesOf($document) as $reviewPage) {
            if ($reviewPage->page === $page) {
                return $reviewPage;
            }
        }

        throw $this->createNotFoundException();
    }

    /**
     * Zurück auf die Seite, auf der der Wert steht — nicht auf die Übersicht. Wer eine
     * Zahl von sechs bestätigt, will die restlichen fünf vor sich behalten.
     */
    private function backToValue(BillingDocument $document, BillingDocumentValue $value): Response
    {
        $page = $value->getPage();

        if (null === $page) {
            return $this->redirectToRoute('billing_document_added', ['id' => $document->getId()]);
        }

        return $this->redirectToRoute('billing_document_page', ['id' => $document->getId(), 'page' => $page]);
    }

    private function backTo(BillingDocument $document): Response
    {
        return $this->redirectToRoute('billing_document_show', ['id' => $document->getId()]);
    }
}
