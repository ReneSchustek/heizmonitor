<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingPeriod;
use App\Entity\PropertyBilling;
use App\Form\PropertyBillingType;
use App\Repository\PropertyBillingRepository;
use App\Repository\UnitRepository;
use App\Service\PropertyAnalysis;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Summen der Liegenschaft und der eigene Anteil daran.
 *
 * Ausschließlich Summen. Aus einer Hausabrechnung werden keine Namen, keine
 * Wohnungskennungen und keine Einzelverbräuche fremder Parteien übernommen — auch dann
 * nicht, wenn sie im Dokument stehen.
 *
 * Die Zahlen werden eingetragen, nicht errechnet. Sie stehen auf der Hausabrechnung; sie
 * aus den eigenen Werten hochzurechnen ergäbe eine Liegenschaftssumme, die niemand
 * abgerechnet hat.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/liegenschaft')]
final class PropertyBillingController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly PropertyBillingRepository $totals,
    ) {
    }

    #[Route('', name: 'property_billing', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, PropertyAnalysis $analysis): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'property_billing.title']);
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $entries[] = ['unit' => $unit, 'shares' => $analysis->forUnit($unit)];
        }

        return $this->render('property_billing/index.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    #[Route('/{id}', name: 'property_billing_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, BillingPeriod $period, PropertyContext $context): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        if ($period->isClosed()) {
            return $this->locked();
        }

        $form = $this->formFor($period);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $totals = $form->getData();
            \assert($totals instanceof PropertyBilling);

            $this->totals->save($totals);
            $this->addFlash('success', 'property_billing.saved');

            return $this->redirectToRoute('property_billing');
        }

        return $this->render('property_billing/form.html.twig', [
            'period' => $period,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/entfernen', name: 'property_billing_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, BillingPeriod $period, PropertyContext $context): Response
    {
        $this->assertProperty($period->getProperty(), $context);
        $this->assertCsrfToken($request, 'property_billing_remove');

        if ($period->isClosed()) {
            return $this->locked();
        }

        $totals = $this->totals->findForPeriod($period);

        if ($totals instanceof PropertyBilling) {
            $this->totals->remove($totals);
            $this->addFlash('success', 'property_billing.removed');
        }

        return $this->redirectToRoute('property_billing');
    }

    private function locked(): Response
    {
        $this->addFlash('error', 'billing.period.locked');

        return $this->redirectToRoute('property_billing');
    }

    /**
     * @return FormInterface<mixed>
     */
    private function formFor(BillingPeriod $period): FormInterface
    {
        return $this->createForm(PropertyBillingType::class, $this->totals->findForPeriod($period), ['period' => $period]);
    }
}
