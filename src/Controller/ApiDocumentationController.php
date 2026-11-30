<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Api\OpenApiDescription;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Das Verzeichnis der Endpunkte.
 *
 * Es steht auf einer eigenen Seite und nicht unter der Token-Verwaltung. Wer ein Token
 * ausgibt, tut etwas; wer das Verzeichnis liest, schlägt nach. Beides untereinander hieße:
 * an langem Nachschlagewerk vorbeiscrollen, um eine Schaltfläche zu finden.
 *
 * Gelesen wird aus derselben Beschreibung, die auch die Maschine bekommt. Eine zweite
 * Liste liefe nach der ersten Änderung auseinander.
 */
#[IsGranted('ROLE_ADMIN')]
final class ApiDocumentationController extends AbstractController
{
    #[Route('/schnittstelle/endpunkte', name: 'api_endpoints', methods: ['GET'])]
    public function index(OpenApiDescription $description): Response
    {
        return $this->render('api/endpoints.html.twig', [
            'endpoints' => $description->paths(),
        ]);
    }
}
