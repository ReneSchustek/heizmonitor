<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;

/**
 * Die Prüfung der Formularmarke, an einer Stelle statt in jedem Controller.
 *
 * Kleine Formulare mit einer Schaltfläche und einer Marke gibt es in der Verwaltung
 * vielfach. Eine vergessene Prüfung fiele dabei niemandem auf: Das Formular funktionierte
 * weiter, nur eben auch von fremden Seiten aus.
 */
trait ChecksFormToken
{
    private function assertCsrfToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
