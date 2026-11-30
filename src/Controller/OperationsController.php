<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Operations\OperationsOverview;
use App\ValueObject\OperationReading;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Betriebsübersicht: ob die Anwendung wirklich arbeitet.
 *
 * Der gefährlichste Zustand ist der stille Stillstand. Läuft die Erfassung nicht mehr,
 * zeigen alle Kacheln weiterhin die zuletzt gespeicherten Werte — und sehen dabei aus wie
 * immer. Diese Seite ist die Sicherung dagegen.
 *
 * Die Innenansicht ist geschützt. Der offene `/health`-Endpunkt bleibt wortkarg; was
 * hier steht — Platz, Antwortzeiten, Warteschlangen —, geht niemanden an, der nicht
 * angemeldet ist.
 */
#[Route('/betrieb')]
#[IsGranted('ROLE_ADMIN')]
final class OperationsController extends AbstractController
{
    #[Route('', name: 'operations', methods: ['GET'])]
    public function index(OperationsOverview $overview): Response
    {
        $readings = $overview->readings();

        return $this->render('operations/index.html.twig', [
            'readings' => $readings,
            'worst' => $overview->worst($readings),
            'causes' => $overview->causes($readings),
        ]);
    }

    /**
     * Dieselben Zahlen als JSON — für eine Überwachung, die sich anmelden kann.
     */
    #[Route('/zustand.json', name: 'operations_json', methods: ['GET'])]
    public function machineReadable(OperationsOverview $overview): JsonResponse
    {
        $readings = $overview->readings();

        return new JsonResponse([
            'status' => $overview->worst($readings)->value,
            'checks' => array_map(static fn (OperationReading $reading): array => $reading->toArray(), $readings),
        ]);
    }
}
