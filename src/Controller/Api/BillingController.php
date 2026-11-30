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
 * Die Abrechnung über die Schnittstelle: Perioden, Ablesungen, Kosten.
 *
 * Beträge und Mengen gehen als Zeichenkette hinaus. Sie werden mit Nachkommastellen
 * gerechnet; als Gleitkommazahl durch JSON gereicht kommt beim Empfänger eine Summe an, die
 * um Cents danebenliegt.
 */
#[IsGranted('ROLE_API_READ')]
#[Route('/api/v1')]
final class BillingController extends AbstractController
{
    use ServesPages;

    #[ApiEndpoint(summary: 'api.doc.billing_periods', filters: ['property', 'limit', 'cursor'])]
    #[Route('/billing-periods', name: 'api_billing_periods', methods: ['GET'])]
    public function periods(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->billingPeriods($this->filterOf($request)));
    }

    #[ApiEndpoint(summary: 'api.doc.billing_readings', filters: ['property', 'room', 'limit', 'cursor'])]
    #[Route('/billing-readings', name: 'api_billing_readings', methods: ['GET'])]
    public function readings(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->readings($this->filterOf($request)));
    }

    #[ApiEndpoint(summary: 'api.doc.costs', filters: ['property', 'limit', 'cursor'])]
    #[Route('/costs', name: 'api_costs', methods: ['GET'])]
    public function costs(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->costs($this->filterOf($request)));
    }
}
