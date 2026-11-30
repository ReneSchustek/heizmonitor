<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\DatabaseHealthCheck;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Der Zustandsendpunkt für die Überwachung.
 *
 * Ohne Anmeldung erreichbar, damit ein Überwachungsdienst ihn abfragen kann, und deshalb
 * wortkarg. Er sagt, ob die Anwendung arbeiten kann, und nennt keine Version, keinen Pfad
 * und keinen Konfigurationswert. Jede weitere Auskunft wäre eine Auskunft an jeden.
 */
final readonly class HealthController
{
    public function __construct(
        private DatabaseHealthCheck $databaseHealthCheck,
    ) {
    }

    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $isReachable = $this->databaseHealthCheck->isReachable();

        return new JsonResponse(
            ['status' => $isReachable ? 'ok' : 'error'],
            $isReachable ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE,
        );
    }
}
