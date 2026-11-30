<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Anmeldung und Abmeldung.
 *
 * Ohne Konto führt die Anwendung nicht in einen offenen Einrichtungsassistenten. Ein
 * solcher Assistent im Netz ist eine Übernahmemöglichkeit: Wer die Adresse zuerst aufruft,
 * legt sich das erste Konto an. Der Weg geht über die Konsole.
 */
final class SecurityController extends AbstractController
{
    #[Route('/anmelden', name: 'security_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils, UserRepository $users): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('dashboard');
        }

        // Statt eines Assistenten steht ein Hinweis da. Das erste Konto entsteht an der
        // Konsole, und an die kommt nur, wer ohnehin auf dem Rechner ist.
        if ($users->isEmpty()) {
            return $this->render('security/no-account.html.twig');
        }

        return $this->render('security/login.html.twig', [
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'last_username' => $authenticationUtils->getLastUsername(),
        ]);
    }

    #[Route('/abmelden', name: 'security_logout', methods: ['GET'])]
    public function logout(): never
    {
        throw new \LogicException('Die Abmeldung fängt die Firewall ab; diese Methode wird nie ausgeführt.');
    }
}
