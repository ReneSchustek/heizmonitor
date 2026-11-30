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
 * Die Auffälligkeiten über die Schnittstelle.
 *
 * Eine Beobachtung ist keine Ursache. Was hinausgeht, sind Messwert und Schwelle — die
 * Deutung überlässt die Schnittstelle dem, der sie liest.
 */
#[IsGranted('ROLE_API_READ')]
#[Route('/api/v1')]
final class AnomalyController extends AbstractController
{
    use ServesPages;

    #[ApiEndpoint(summary: 'api.doc.anomalies', filters: ['property', 'room', 'device', 'from', 'until', 'limit', 'cursor'])]
    #[Route('/anomalies', name: 'api_anomalies', methods: ['GET'])]
    public function anomalies(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->anomalies($this->filterOf($request)));
    }
}
