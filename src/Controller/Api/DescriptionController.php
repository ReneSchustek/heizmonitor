<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Attribute\ApiEndpoint;
use App\Service\Api\OpenApiDescription;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die maschinenlesbare Beschreibung der Schnittstelle.
 *
 * Auch sie verlangt ein Token. Sie zählt auf, was es gibt — für jemanden, der sich
 * umsieht, ist das eine Landkarte. `/health` bleibt die einzige offene Adresse.
 */
#[IsGranted('ROLE_API_READ')]
#[Route('/api/v1')]
final class DescriptionController extends AbstractController
{
    #[ApiEndpoint(summary: 'api.doc.openapi')]
    #[Route('/openapi.json', name: 'api_openapi', methods: ['GET'])]
    public function openapi(OpenApiDescription $description): JsonResponse
    {
        return new JsonResponse($description->build());
    }
}
