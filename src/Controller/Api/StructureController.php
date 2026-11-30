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
 * Objekte, Räume und Geräte über die Schnittstelle.
 *
 * Der Controller entscheidet nichts. Er liest den Filter aus der Anfrage und reicht ihn
 * weiter; was daraus wird, steht im Lesedienst. Ein Controller mit Abfragen darin wäre die
 * zwölfte Stelle, an der die Blätterung ein wenig anders funktioniert.
 */
#[IsGranted('ROLE_API_READ')]
#[Route('/api/v1')]
final class StructureController extends AbstractController
{
    use ServesPages;

    #[ApiEndpoint(summary: 'api.doc.properties', filters: ['limit', 'cursor'])]
    #[Route('/properties', name: 'api_properties', methods: ['GET'])]
    public function properties(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->properties($this->filterOf($request)));
    }

    #[ApiEndpoint(summary: 'api.doc.rooms', filters: ['property', 'limit', 'cursor'])]
    #[Route('/rooms', name: 'api_rooms', methods: ['GET'])]
    public function rooms(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->rooms($this->filterOf($request)));
    }

    #[ApiEndpoint(summary: 'api.doc.devices', filters: ['property', 'room', 'limit', 'cursor'])]
    #[Route('/devices', name: 'api_devices', methods: ['GET'])]
    public function devices(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->devices($this->filterOf($request)));
    }
}
