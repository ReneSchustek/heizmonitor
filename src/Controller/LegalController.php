<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\LegalDetails;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Impressum und Datenschutzerklärung.
 *
 * Beide stehen offen. Wer wissen will, wer eine Anwendung betreibt und was sie mit
 * seinen Daten tut, soll sich dafür nicht erst anmelden müssen — und wer sich anmelden
 * soll, will es vorher wissen.
 *
 * Die Angaben kommen aus den Einstellungen. Fehlen sie, sagt die Seite das und erfindet
 * keinen Betreiber.
 */
final class LegalController extends AbstractController
{
    #[Route('/impressum', name: 'legal_notice', methods: ['GET'])]
    public function notice(LegalDetails $details): Response
    {
        return $this->render('legal/notice.html.twig', [
            'operator' => $details->operator(),
        ]);
    }

    #[Route('/datenschutz', name: 'legal_privacy', methods: ['GET'])]
    public function privacy(LegalDetails $details): Response
    {
        return $this->render('legal/privacy.html.twig', [
            'operator' => $details->operator(),
        ]);
    }
}
