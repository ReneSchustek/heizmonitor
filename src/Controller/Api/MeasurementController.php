<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Attribute\ApiEndpoint;
use App\Service\Api\ApiFeed;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Messreihe über die Schnittstelle: Rohwerte, Tageskennzahlen, Heizintervalle.
 *
 * Geblättert wird über Zeiger. Eine Messreihe über Jahre hat Millionen Zeilen; ein Versatz
 * ließe die Datenbank bei jeder Seite alles davor lesen und wegwerfen.
 *
 * Ein Heizintervall ist Heizaktivität und kein Verbrauch. Es trägt Sekunden
 * und Ventilstellung, aber keine Verbrauchseinheit.
 */
#[IsGranted('ROLE_API_READ')]
#[Route('/api/v1')]
final class MeasurementController extends AbstractController
{
    use ServesPages;

    #[ApiEndpoint(summary: 'api.doc.measurements', filters: ['property', 'room', 'device', 'metric', 'from', 'until', 'limit', 'cursor'])]
    #[Route('/measurements', name: 'api_measurements', methods: ['GET'])]
    public function measurements(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->measurements($this->filterOf($request)));
    }

    #[ApiEndpoint(summary: 'api.doc.statistics', filters: ['property', 'room', 'device', 'from', 'until', 'limit', 'cursor'])]
    #[Route('/statistics', name: 'api_statistics', methods: ['GET'])]
    public function statistics(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->statistics($this->filterOf($request)));
    }

    #[ApiEndpoint(summary: 'api.doc.heating_intervals', filters: ['property', 'room', 'device', 'from', 'until', 'limit', 'cursor'])]
    #[Route('/heating-intervals', name: 'api_heating_intervals', methods: ['GET'])]
    public function heatingIntervals(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->heatingIntervals($this->filterOf($request)));
    }
}
