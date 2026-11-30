<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UnitRepository;
use App\Service\PropertyContext;
use App\Service\WaterAnalysis;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Der Wasserverbrauch, getrennt von der Wärme.
 *
 * Eigene Seite, weil es eine eigene Größe ist. Kubikmeter und Verbrauchseinheiten unter
 * einer Überschrift verwischen beides; und Wasser wird nach eigenem Preis abgerechnet.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/wasser')]
final class WaterController extends AbstractController
{
    #[Route('', name: 'water', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, WaterAnalysis $analysis): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'water.title']);
        }

        return $this->render('water/index.html.twig', [
            'property' => $property,
            'overviews' => array_map($analysis->forUnit(...), $units->findFor($property)),
        ]);
    }
}
