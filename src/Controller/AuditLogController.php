<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AuditLogFilter;
use App\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Das Änderungsprotokoll — ausschließlich zum Lesen.
 *
 * Es gibt hier keine Route zum Ändern und keine zum Löschen, und das ist keine Auslassung:
 * Ein Protokoll, das sich bereinigen lässt, belegt nichts.
 */
#[IsGranted('ROLE_ADMIN')]
final class AuditLogController extends AbstractController
{
    #[Route('/protokoll', name: 'audit_log', methods: ['GET'])]
    public function index(
        Request $request,
        AuditLogRepository $entries,
        #[Autowire('%app.display_timezone%')]
        string $fallbackTimezone,
    ): Response {
        $user = $this->getUser();
        $filter = AuditLogFilter::fromRequest($request, new \DateTimeZone($user instanceof User ? $user->getTimezone() : $fallbackTimezone));
        $page = max(1, $request->query->getInt('seite', 1));
        $total = $entries->countMatching($filter);

        return $this->render('audit/index.html.twig', [
            'entries' => $entries->findPage($filter, $page),
            'filter' => $filter,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / AuditLogRepository::PAGE_SIZE)),
            'total' => $total,
            'subject_types' => $entries->subjectTypes(),
            'actors' => $entries->actors(),
        ]);
    }
}
