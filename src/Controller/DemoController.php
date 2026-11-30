<?php

declare(strict_types=1);

namespace App\Controller;

use App\Message\InstallDemo;
use App\Service\Demo\DemoInstaller;
use App\Service\Demo\DemoRemoval;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Der Demo-Bestand aus der Oberfläche heraus.
 *
 * Angelegt wird im Hintergrund. Zwei Jahre Messdaten sind sehr viele Zeilen; ein Browser,
 * der darauf wartet, bricht vorher ab.
 *
 * Neben echten Daten geschieht nichts. Die Konsole kennt für diesen Fall ein
 * ausdrückliches `--force`; in der Oberfläche gibt es keines — wer echte Daten hat, braucht
 * keinen erfundenen Bestand daneben.
 */
#[Route('/demo')]
#[IsGranted('ROLE_ADMIN')]
final class DemoController extends AbstractController
{
    use ChecksFormToken;

    /** Der Startwert der Oberfläche. Wer einen anderen will, nimmt die Konsole. */
    private const int SEED = 1;

    /**
     * Über so viele Tage entsteht der Bestand — zwei Jahre.
     *
     * Zwei, weil die Gegenüberstellung zwei Abrechnungsjahre braucht: Mit einem läge nur
     * die halbe Auswertung im gemessenen Zeitraum.
     */
    private const int DAYS = 730;

    #[Route('/anlegen', name: 'demo_install', methods: ['POST'])]
    public function install(Request $request, DemoInstaller $installer, MessageBusInterface $bus): Response
    {
        $this->assertCsrfToken($request, 'demo_install');

        if ($installer->hasRealData()) {
            $this->addFlash('error', 'demo.refused');

            return $this->redirectToRoute('settings');
        }

        $bus->dispatch(new InstallDemo(self::SEED, self::DAYS));
        $this->addFlash('success', 'demo.queued');

        return $this->redirectToRoute('settings');
    }

    #[Route('/entfernen', name: 'demo_remove', methods: ['POST'])]
    public function remove(Request $request, DemoRemoval $removal): Response
    {
        $this->assertCsrfToken($request, 'demo_remove');

        $removal->remove();
        $this->addFlash('success', 'demo.removed');

        return $this->redirectToRoute('settings');
    }
}
