<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\Unit;
use App\Form\BillingPeriodType;
use App\Form\CostType;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\PropertyBillingRepository;
use App\Repository\UnitRepository;
use App\Service\BillingOverview;
use App\Service\BillingPeriods;
use App\Service\CostAnalysis;
use App\Service\CostDistribution;
use App\Service\ForecastService;
use App\Service\MeterOverview;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Abrechnungsperioden mit ihren Kosten.
 *
 * Eine Periode ist kein Kalenderjahr, sondern ein Zeitraum mit Namen, etwa vom 1. Dezember
 * bis zum 30. November.
 *
 * Eine abgeschlossene Periode ist gesperrt. Wer sie wieder öffnet, tut das absichtlich,
 * und der Vorgang steht im Änderungsprotokoll — eine Abrechnung, an der sich nach dem
 * Abschluss unbemerkt etwas ändern lässt, belegt nichts.
 *
 * Gerechnet wird nur summiert. Was der Verteilerschlüssel bedeutet und ob die Abrechnung
 * stimmt, gehört zur Abrechnungsprüfung — nachgebaut wird sie nie.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung')]
final class BillingController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly BillingPeriodRepository $periods,
        private readonly BillingPeriods $billing,
        private readonly CostAnalysis $analysis,
        private readonly CostDistribution $distribution,
        private readonly ForecastService $forecasts,
    ) {
    }

    #[Route('', name: 'billing', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, BillingOverview $overview): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'billing.title']);
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $entries[] = [
                'unit' => $unit,
                'periods' => array_map(
                    static fn (BillingPeriod $period): array => ['period' => $period, 'balance' => $overview->of($period)],
                    $this->periods->findForUnit($unit),
                ),
                // Eine Lücke ist ein Zeitraum, für den keine Abrechnung vorliegt. Das kommt
                // vor — verschwiegen wäre es eine Behauptung von Vollständigkeit.
                'gaps' => $this->billing->gapsFor($unit),
            ];
        }

        return $this->render('billing/index.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    #[Route('/neu/{unit}', name: 'billing_period_new', requirements: ['unit' => '\d+'], methods: ['GET', 'POST'])]
    public function create(Request $request, Unit $unit, PropertyContext $context, TranslatorInterface $translator): Response
    {
        $this->assertProperty($unit->getProperty(), $context);

        // Der Vorschlag schließt an die letzte Periode an und ist gleich lang. Ein
        // Vorschlag, keine Vorgabe: Wer andere Termine hat, überschreibt sie.
        $suggestion = $this->billing->suggestNext($unit);
        $period = new BillingPeriod($unit, $suggestion['name'], $suggestion['startsOn'], $suggestion['endsOn']);

        return $this->save($request, $period, 'billing.period.created', $translator);
    }

    #[Route('/{id}', name: 'billing_period_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(BillingPeriod $period, PropertyContext $context, BillingOverview $overview): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->render('billing/show.html.twig', [
            'period' => $period,
            'balance' => $overview->of($period),
            // Für die laufende Periode die Hochrechnung, als Prognose gekennzeichnet. Eine
            // abgeschlossene Periode braucht keine: Ihr Ergebnis steht fest.
            'forecast' => $period->isClosed() ? null : $this->forecasts->forPeriod($period),
        ]);
    }

    /**
     * Die Kostenposten der Periode.
     *
     * Auf einer eigenen Seite und nicht unter dem Saldo. Zwölf Posten, ein Formular,
     * die Aufteilung nach Arten und der Verteilerschlüssel sind zusammen länger als ein
     * Bildschirm — und wer den Saldo sucht, wollte sie gar nicht sehen.
     */
    #[Route('/{id}/kosten', name: 'billing_costs', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function costs(BillingPeriod $period, PropertyContext $context, CostRepository $costs): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->showCosts($period, $costs, $this->costForm($period));
    }

    #[Route('/{id}/verbrauch', name: 'billing_consumption', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function consumption(BillingPeriod $period, PropertyContext $context, MeterOverview $meters): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->render('billing/consumption.html.twig', [
            'period' => $period,
            'consumption' => $meters->consumptionIn($period),
        ]);
    }

    #[Route('/{id}/bearbeiten', name: 'billing_period_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, BillingPeriod $period, PropertyContext $context, TranslatorInterface $translator): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        if ($period->isClosed()) {
            $this->addFlash('error', 'billing.period.locked');

            return $this->redirectToRoute('billing_period_show', ['id' => $period->getId()]);
        }

        return $this->save($request, $period, 'billing.period.saved', $translator);
    }

    /**
     * Schließt eine Periode ab oder hebt die Sperre wieder auf.
     */
    #[Route('/{id}/abschluss', name: 'billing_period_close', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function close(Request $request, BillingPeriod $period, PropertyContext $context): Response
    {
        $this->assertProperty($period->getProperty(), $context);
        $this->assertCsrfToken($request, 'billing_period_close');

        if ($period->isClosed()) {
            // Das Aufheben der Sperre steht im Änderungsprotokoll — dafür sorgt der
            // Zustandswechsel an der Entität, nicht ein eigener Eintrag hier.
            $this->billing->reopen($period);
            $this->addFlash('success', 'billing.period.reopened');
        } else {
            $this->billing->close($period);
            $this->addFlash('success', 'billing.period.closed');
        }

        return $this->redirectToRoute('billing_period_show', ['id' => $period->getId()]);
    }

    #[Route('/{id}/entfernen', name: 'billing_period_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        BillingPeriod $period,
        PropertyContext $context,
        CostRepository $costs,
        MeterReadingRepository $readings,
        PropertyBillingRepository $totals,
    ): Response {
        $this->assertProperty($period->getProperty(), $context);
        $this->assertCsrfToken($request, 'billing_period_remove');

        if ($period->isClosed()) {
            $this->addFlash('error', 'billing.period.locked');

            return $this->redirectToRoute('billing_period_show', ['id' => $period->getId()]);
        }

        // Kosten, Ablesungen und Liegenschaftssummen hängen mit `ON DELETE CASCADE` an der
        // Periode: Die Datenbank nähme sie ohne Rückfrage mit.
        if ([] !== $costs->findForPeriod($period) || [] !== $readings->findForPeriod($period) || null !== $totals->findForPeriod($period)) {
            $this->addFlash('error', 'billing.period.has_data');

            return $this->redirectToRoute('billing_period_show', ['id' => $period->getId()]);
        }

        $this->periods->remove($period);
        $this->addFlash('success', 'billing.period.removed');

        return $this->redirectToRoute('billing');
    }

    #[Route('/{id}/kosten', name: 'billing_cost_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addCost(Request $request, BillingPeriod $period, PropertyContext $context, CostRepository $costs): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        if ($period->isClosed()) {
            $this->addFlash('error', 'billing.period.locked');

            return $this->redirectToRoute('billing_costs', ['id' => $period->getId()]);
        }

        $form = $this->costForm($period);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $cost = $form->getData();
            \assert($cost instanceof Cost);

            $costs->save($cost);
            $this->addFlash('success', 'billing.cost.added');

            return $this->redirectToRoute('billing_costs', ['id' => $period->getId()]);
        }

        return $this->showCosts($period, $costs, $form);
    }

    /**
     * Die Kostenseite — von beiden Wegen dorthin aus derselben Stelle.
     *
     * Ein gescheiterter Posten führt auf dieselbe Seite zurück wie ein Aufruf. Die Daten
     * dafür zweimal zusammenzustellen hieße, dass die eine Fassung irgendwann eine Kachel
     * weniger führt als die andere — und niemand merkt, auf welchem Weg.
     *
     * @param FormInterface<?Cost> $form
     */
    private function showCosts(BillingPeriod $period, CostRepository $costs, FormInterface $form): Response
    {
        return $this->render('billing/costs.html.twig', [
            'period' => $period,
            'costs' => $costs->findForPeriod($period),
            'breakdown' => $this->analysis->breakdownFor($period),
            'split' => $this->distribution->forPeriod($period),
            'form' => $form->createView(),
        ]);
    }

    /**
     * Berichtigt einen Kostenposten.
     *
     * Auf einer eigenen Seite und nicht in der Liste. Ein Formular je Zeile wäre auf
     * einer Abrechnung mit zwölf Posten eine Wand aus Feldern, in der niemand den einen
     * findet, den er ändern will.
     *
     * Eine abgeschlossene Periode ist gesperrt — auch hier.
     */
    #[Route('/kosten/{id}/bearbeiten', name: 'billing_cost_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function changeCost(Request $request, Cost $cost, PropertyContext $context, CostRepository $costs): Response
    {
        $period = $cost->getPeriod();
        $this->assertProperty($period->getProperty(), $context);

        if ($period->isClosed()) {
            $this->addFlash('error', 'billing.period.locked');

            return $this->redirectToRoute('billing_costs', ['id' => $period->getId()]);
        }

        $form = $this->createForm(CostType::class, $cost, ['period' => $period]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Das Formular hat den Posten an Ort und Stelle geändert; ein zweiter Griff auf
            // die Formulardaten holte dasselbe Objekt noch einmal.
            $costs->save($cost);
            $this->addFlash('success', 'billing.cost.saved');

            return $this->redirectToRoute('billing_costs', ['id' => $period->getId()]);
        }

        return $this->render('billing/cost-form.html.twig', [
            'period' => $period,
            'cost' => $cost,
            'form' => $form,
        ]);
    }

    #[Route('/kosten/{id}/entfernen', name: 'billing_cost_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function removeCost(Request $request, Cost $cost, PropertyContext $context, CostRepository $costs): Response
    {
        $period = $cost->getPeriod();
        $this->assertProperty($period->getProperty(), $context);
        $this->assertCsrfToken($request, 'billing_cost_remove');

        if ($period->isClosed()) {
            $this->addFlash('error', 'billing.period.locked');
        } else {
            $costs->remove($cost);
            $this->addFlash('success', 'billing.cost.removed');
        }

        return $this->redirectToRoute('billing_costs', ['id' => $period->getId()]);
    }

    /**
     * Das Formular für einen neuen Kostenposten dieser Periode.
     *
     * Es beginnt ohne Datensatz: Der Posten entsteht erst aus dem, was jemand einträgt.
     *
     * @return FormInterface<?Cost>
     */
    private function costForm(BillingPeriod $period): FormInterface
    {
        return $this->createForm(CostType::class, null, [
            'period' => $period,
            'action' => $this->generateUrl('billing_cost_add', ['id' => (int) $period->getId()]),
        ]);
    }

    private function save(Request $request, BillingPeriod $period, string $message, TranslatorInterface $translator): Response
    {
        $form = $this->createForm(BillingPeriodType::class, $period);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->acceptable($form, $period, $translator)) {
            $this->periods->save($period);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('billing_period_show', ['id' => $period->getId()]);
        }

        return $this->render('billing/form.html.twig', [
            'form' => $form,
            'period' => $period,
        ]);
    }

    /**
     * Ob der Zeitraum als Periode taugt — Überschneidungen wären zwei Wahrheiten über
     * dieselbe Rechnung.
     *
     * @param FormInterface<BillingPeriod> $form
     */
    private function acceptable(FormInterface $form, BillingPeriod $period, TranslatorInterface $translator): bool
    {
        $refusal = $this->billing->refusalFor(
            $period->getUnit(),
            $period->getStartsOn(),
            $period->getEndsOn(),
            $period->getId(),
        );

        if (null === $refusal) {
            return true;
        }

        // Der Grund steht im gewöhnlichen Katalog. Übersetzt wird er hier, weil die
        // Formularanzeige eine Fehlermeldung nur noch durch "validators" schickt.
        $form->get('startsOn')->addError(new FormError($translator->trans($refusal)));

        return false;
    }
}
