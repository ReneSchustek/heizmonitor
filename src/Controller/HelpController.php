<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\HelpTopic;
use App\Service\LegalDetails;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Die Hilfe.
 *
 * Sie steht in der Anwendung und nicht nur im Repository. Wer vor der Oberfläche sitzt
 * und nicht weiterkommt, sucht die Antwort dort — ein Handbuch, das man erst finden muss,
 * wird nicht gelesen.
 *
 * Sie ersetzt das Handbuch nicht, sie greift vor. Hier stehen kurze Antworten auf die
 * Fragen, die sich beim Bedienen stellen; das Ausführliche steht unter `docs/`.
 */
final class HelpController extends AbstractController
{
    #[Route('/hilfe', name: 'help', methods: ['GET'])]
    public function index(LegalDetails $details): Response
    {
        return $this->render('help/index.html.twig', [
            'topics' => HelpTopic::cases(),
            // Der Verweis auf das Handbuch erscheint nur, wenn eine Quelltext-Adresse
            // eingetragen ist; ohne sie führte er ins Leere.
            'source' => $details->sourceUrl(),
        ]);
    }
}
