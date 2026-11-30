<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UnitRepository;
use App\Service\CostAnalysis;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Der Kostenverlauf über die Abrechnungsperioden.
 *
 * Die Zahl, auf die es hier ankommt, ist der Preis je Verbrauchseinheit. Eine gestiegene
 * Gesamtsumme kann am eigenen Verhalten liegen; ein gestiegener Preis je Einheit liegt es
 * nicht. Wer beides nicht trennt, sucht die Ursache am falschen Ende.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/kostenverlauf')]
final class CostAnalysisController extends AbstractController
{
    #[Route('', name: 'cost_trend', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, CostAnalysis $analysis): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'cost.trend_title']);
        }

        return $this->render('cost/trend.html.twig', [
            'property' => $property,
            'trends' => array_map($analysis->trendFor(...), $units->findFor($property)),
        ]);
    }
}
