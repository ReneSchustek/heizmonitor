<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingPeriod;
use App\Entity\MeterReading;
use App\Form\MeterReadingType;
use App\Repository\MeterReadingRepository;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Ablesungen einer Abrechnungsperiode.
 *
 * Je Gerät und Periode genau eine. Eine zweite über denselben Zeitraum wäre ein
 * doppelter Verbrauch, den keine Auswertung mehr auseinanderhält — sie wird abgewiesen und
 * nicht stillschweigend zur bestehenden addiert.
 *
 * Eine abgeschlossene Periode ist gesperrt. Was an ihr hängt, ist abgerechnet; wer daran
 * ändern will, öffnet sie zuerst und tut das absichtlich.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/{period}/ablesungen', requirements: ['period' => '\d+'])]
final class MeterReadingController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly MeterReadingRepository $readings,
    ) {
    }

    #[Route('', name: 'meter_readings', methods: ['GET'])]
    public function index(BillingPeriod $period, PropertyContext $context): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->render('meter/readings.html.twig', [
            'period' => $period,
            'readings' => $this->readings->findForPeriod($period),
        ]);
    }

    #[Route('/neu', name: 'meter_reading_new', methods: ['GET', 'POST'])]
    public function create(Request $request, BillingPeriod $period, PropertyContext $context): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        if ($period->isClosed()) {
            $this->addFlash('error', 'billing.period.locked');

            return $this->redirectToRoute('meter_readings', ['period' => $period->getId()]);
        }

        return $this->save($request, $period, null, 'meter.reading.created');
    }

    #[Route('/{id}/bearbeiten', name: 'meter_reading_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, BillingPeriod $period, MeterReading $reading, PropertyContext $context): Response
    {
        $this->assertProperty($period->getProperty(), $context);
        $this->assertReadingBelongs($reading, $period);

        if ($period->isClosed()) {
            $this->addFlash('error', 'billing.period.locked');

            return $this->redirectToRoute('meter_readings', ['period' => $period->getId()]);
        }

        return $this->save($request, $period, $reading, 'meter.reading.saved');
    }

    #[Route('/{id}/entfernen', name: 'meter_reading_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, BillingPeriod $period, MeterReading $reading, PropertyContext $context): Response
    {
        $this->assertProperty($period->getProperty(), $context);
        $this->assertReadingBelongs($reading, $period);
        $this->assertCsrfToken($request, 'meter_reading_remove');

        if ($period->isClosed()) {
            $this->addFlash('error', 'billing.period.locked');

            return $this->redirectToRoute('meter_readings', ['period' => $period->getId()]);
        }

        $this->readings->remove($reading);
        $this->addFlash('success', 'meter.reading.removed');

        return $this->redirectToRoute('meter_readings', ['period' => $period->getId()]);
    }

    /**
     * Eine Ablesung gehört zu genau einer Periode. Über die Adresszeile eine fremde
     * hereinzureichen ergäbe eine Bearbeitung in der falschen Abrechnung.
     */
    private function assertReadingBelongs(MeterReading $reading, BillingPeriod $period): void
    {
        if ($reading->getPeriod()->getId() !== $period->getId()) {
            throw $this->createNotFoundException();
        }
    }

    private function save(Request $request, BillingPeriod $period, ?MeterReading $reading, string $message): Response
    {
        $form = $this->createForm(MeterReadingType::class, $reading, ['period' => $period]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $saved = $form->getData();
            \assert($saved instanceof MeterReading);
            $existing = $this->readings->findForDeviceAndPeriod($saved->getDevice(), $period);

            if ($existing instanceof MeterReading && $existing->getId() !== $saved->getId()) {
                $this->addFlash('error', 'meter.reading.duplicate');
            } else {
                $this->readings->save($saved);
                $this->addFlash('success', $message);

                if ($saved->isDeclining()) {
                    // Hinterfragt und nicht abgewiesen: Ein rückläufiger Stand ist meist ein
                    // Zählerwechsel. Die Eingabe zurückzuweisen hieße, einen richtigen
                    // Sachverhalt für einen Fehler zu halten.
                    $this->addFlash('warn', 'meter.reading.declining');
                }

                return $this->redirectToRoute('meter_readings', ['period' => $period->getId()]);
            }
        }

        return $this->render('meter/reading-form.html.twig', [
            'form' => $form,
            'period' => $period,
            'reading' => $reading,
        ]);
    }
}
