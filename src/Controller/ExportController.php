<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingPeriod;
use App\Entity\ExportJob;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\ExportFormat;
use App\Enum\ExportSubject;
use App\Form\ExportType;
use App\Message\RunExport;
use App\Repository\ExportJobRepository;
use App\Service\Export\ExportRunner;
use App\Service\Export\ExportSource;
use App\Service\Export\GermanValue;
use App\Service\PropertyContext;
use App\ValueObject\ExportRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Ausgabe der eigenen Daten.
 *
 * Jeder Lauf entsteht im Hintergrund. Ein Export über zwei Jahre Messwerte darf keinen
 * Aufruf blockieren; damit es dafür nicht zwei Wege gibt — einen schnellen und einen
 * langsamen —, geht jeder denselben. Der Lauf steht sofort in der Liste, die Datei kommt
 * gleich danach.
 *
 * Die Druckansicht ist der Weg zum PDF. Sie zeigt eine begrenzte Zahl von Zeilen: Ein
 * Druck über Millionen Zeilen ist kein Bericht mehr.
 *
 * Die Datei liegt außerhalb des Webverzeichnisses und geht nur über diesen Endpunkt
 * hinaus.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/export')]
final class ExportController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use KnowsTheUser;

    /**
     * So viele Zeilen zeigt die Druckansicht. Mehr ist kein Bericht mehr.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int PRINTABLE = 2000;

    public function __construct(
        private readonly ExportJobRepository $jobs,
        private readonly ExportRunner $runner,
    ) {
    }

    #[Route('', name: 'exports', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        PropertyContext $context,
        MessageBusInterface $bus,
        ClockInterface $clock,
    ): Response {
        $property = $context->current();

        if (!$property instanceof Property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'export.title']);
        }

        $form = $this->createForm(ExportType::class, null, ['property' => $property]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $asked = $this->requestFrom($form, $property);

            if (!$asked->format->isFile()) {
                return $this->redirectToRoute('export_print', $asked->toArray());
            }

            $job = new ExportJob($property, $asked->subject, $asked->format, $asked->toArray(), $clock->now(), $this->actor());
            $this->jobs->save($job);
            $bus->dispatch(new RunExport((int) $job->getId()));
            $this->addFlash('success', 'export.queued');

            return $this->redirectToRoute('exports');
        }

        return $this->render('export/index.html.twig', [
            'form' => $form,
            'jobs' => $this->jobs->findForProperty($property),
        ]);
    }

    /**
     * Die Druckansicht — der Weg zum PDF.
     */
    #[Route('/druck', name: 'export_print', methods: ['GET'])]
    public function print(Request $request, PropertyContext $context, ExportSource $source, GermanValue $german): Response
    {
        $property = $context->current();

        if (!$property instanceof Property) {
            return $this->redirectToRoute('exports');
        }

        $subject = $request->query->getString('subject', ExportSubject::Measurements->value);
        $format = $request->query->getString('format', ExportFormat::Csv->value);

        if (null === ExportSubject::tryFrom($subject) || null === ExportFormat::tryFrom($format)) {
            throw $this->createNotFoundException();
        }

        $asked = ExportRequest::fromArray([...$request->query->all(), 'property' => $property->getId()]);
        $header = $source->header($asked->subject);
        $rows = [];

        // Dieselbe Schreibweise wie in der Datei: Auf einem Ausdruck stünde sonst eine
        // englische Zahl in einem deutschen Satz.
        foreach ($source->rows($asked) as $row) {
            $rows[] = array_map(static fn (string $column): string => $german->of($row[$column] ?? null), array_keys($header));

            if (\count($rows) >= self::PRINTABLE) {
                break;
            }
        }

        return $this->render('export/print.html.twig', [
            'property' => $property,
            'request' => $asked,
            'header' => $header,
            'rows' => $rows,
            'limited' => \count($rows) >= self::PRINTABLE,
        ]);
    }

    #[Route('/{id}/datei', name: 'export_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(ExportJob $job, PropertyContext $context): Response
    {
        $this->assertProperty($job->getProperty(), $context);
        $path = $this->runner->pathOf($job);

        if (null === $path) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $job->getFormat()->mediaType());
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, (string) $job->getFileName());

        return $response;
    }

    #[Route('/{id}/entfernen', name: 'export_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, ExportJob $job, PropertyContext $context): Response
    {
        $this->assertProperty($job->getProperty(), $context);
        $this->assertCsrfToken($request, 'export_remove');

        $this->runner->discard($job);
        $this->jobs->remove($job);
        $this->addFlash('success', 'export.removed');

        return $this->redirectToRoute('exports');
    }

    /**
     * Die Frage, wie sie aus dem Formular kommt.
     *
     * @param FormInterface<null> $form
     */
    private function requestFrom(FormInterface $form, Property $property): ExportRequest
    {
        $subject = $form->get('subject')->getData();
        $format = $form->get('format')->getData();
        $until = $form->get('until')->getData();

        return new ExportRequest(
            $subject instanceof ExportSubject ? $subject : ExportSubject::Measurements,
            $format instanceof ExportFormat ? $format : ExportFormat::Csv,
            (int) $property->getId(),
            $this->momentOf($form, 'from'),
            // Nach außen ist das Ende einschließend: Wer „bis 31.03." wählt, meint den
            // 31. März mit. Innen bleibt es ausschließend.
            $until instanceof \DateTimeImmutable ? $until->setTime(0, 0)->modify('+1 day') : null,
            $this->identifierOf($form, 'room', Room::class),
            $this->identifierOf($form, 'device', SmartHomeDevice::class),
            $this->identifierOf($form, 'period', BillingPeriod::class),
        );
    }

    /**
     * @param FormInterface<null> $form
     */
    private function momentOf(FormInterface $form, string $field): ?\DateTimeImmutable
    {
        $value = $form->get($field)->getData();

        return $value instanceof \DateTimeImmutable ? $value->setTime(0, 0) : null;
    }

    /**
     * @param FormInterface<null>  $form
     * @param class-string         $class
     */
    private function identifierOf(FormInterface $form, string $field, string $class): ?int
    {
        $value = $form->get($field)->getData();

        return $value instanceof $class && method_exists($value, 'getId') ? (int) $value->getId() : null;
    }
}
