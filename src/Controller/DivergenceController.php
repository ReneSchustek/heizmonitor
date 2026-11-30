<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingPeriod;
use App\Repository\BillingPeriodRepository;
use App\Repository\UnitRepository;
use App\Service\DivergenceAnalysis;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Gegenüberstellung von eigener Messung und fremder Abrechnung.
 *
 * Das ist die Ansicht, wegen der es das Projekt gibt. Sie stellt zwei Reihen
 * nebeneinander und rechnet sie nicht ineinander um. Was sie sagt, ist ein Befund über den
 * Abstand zweier Veränderungsraten — keine Ursache und schon gar kein Vorwurf.
 *
 * Der Bericht ist zum Ausdrucken da. Er ist die Grundlage für eine Rückfrage beim
 * Abrechner und muss deshalb ohne die Anwendung lesbar sein.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/messvergleich')]
final class DivergenceController extends AbstractController
{
    use ChecksProperty;

    #[Route('', name: 'divergence', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, BillingPeriodRepository $periods, DivergenceAnalysis $analysis): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'divergence.title']);
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $latest = $periods->findLatestFor($unit);

            $entries[] = [
                'unit' => $unit,
                'report' => null === $latest ? null : $analysis->forPeriod($latest),
            ];
        }

        return $this->render('divergence/index.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    /**
     * Die Gegenüberstellung einer bestimmten Periode.
     */
    #[Route('/{id}', name: 'divergence_period', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function period(BillingPeriod $period, PropertyContext $context, DivergenceAnalysis $analysis): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->render('divergence/period.html.twig', [
            'period' => $period,
            'report' => $analysis->forPeriod($period),
        ]);
    }

    /**
     * Die druckbare Fassung — ohne Navigation, mit allem, was zum Verstehen nötig ist.
     */
    #[Route('/{id}/bericht', name: 'divergence_report', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function report(BillingPeriod $period, PropertyContext $context, DivergenceAnalysis $analysis): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->render('divergence/report.html.twig', [
            'period' => $period,
            'report' => $analysis->forPeriod($period),
        ]);
    }
}
