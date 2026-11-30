<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ApiToken;
use App\Enum\ApiScope;
use App\Form\ApiTokenType;
use App\Repository\ApiTokenRepository;
use App\Service\ApiTokens;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Zugriffstoken der Schnittstelle.
 *
 * Der Schlüssel wird genau einmal angezeigt. Danach gibt es ihn nirgends mehr: Abgelegt
 * ist nur sein Hash. Wer ihn nicht notiert, legt ein neues Token an — unbequem und der
 * einzige Weg, bei dem ein gestohlener Datenbestand keine Zugänge enthält.
 *
 * Widerrufen statt entfernen. Ein widerrufenes Token bleibt in der Liste: Wer wissen
 * will, ob ein Zugang bestand und wann er zuletzt benutzt wurde, findet es sonst nirgends
 * mehr. Entfernt wird nur, was nie benutzt wurde.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/schnittstelle/token')]
final class ApiTokenController extends AbstractController
{
    use ChecksFormToken;
    use KnowsTheUser;

    public function __construct(
        private readonly ApiTokenRepository $tokens,
        private readonly ApiTokens $service,
    ) {
    }

    #[Route('', name: 'api_tokens', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $form = $this->createForm(ApiTokenType::class);
        $form->handleRequest($request);
        $issued = null;

        if ($form->isSubmitted() && $form->isValid()) {
            $issued = $this->issue($form);
        }

        return $this->render('api/index.html.twig', [
            'form' => $form,
            'tokens' => $this->tokens->findAllNewestFirst(),
            'issued' => $issued,
        ]);
    }

    #[Route('/{id}/widerrufen', name: 'api_token_revoke', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function revoke(Request $request, ApiToken $token): Response
    {
        $this->assertCsrfToken($request, 'api_token_revoke');
        $this->service->revoke($token);
        $this->addFlash('success', 'api.token.revoked');

        return $this->redirectToRoute('api_tokens');
    }

    #[Route('/{id}/entfernen', name: 'api_token_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, ApiToken $token): Response
    {
        $this->assertCsrfToken($request, 'api_token_remove');

        // Ein benutztes Token bleibt: Seine Spur im Änderungsprotokoll verlöre sonst den
        // Namen, auf den sie sich beruft.
        if ($token->getLastUsedAt() instanceof \DateTimeImmutable) {
            $this->addFlash('error', 'api.token.removed_in_use');

            return $this->redirectToRoute('api_tokens');
        }

        $this->tokens->remove($token);
        $this->addFlash('success', 'api.token.removed');

        return $this->redirectToRoute('api_tokens');
    }

    /**
     * Stellt das Token aus und liefert den Schlüssel, der nur jetzt sichtbar ist.
     *
     * @param FormInterface<null> $form
     */
    private function issue(FormInterface $form): string
    {
        $chosen = $form->get('umfang')->getData();
        $scopes = [];

        foreach (is_iterable($chosen) ? $chosen : [] as $scope) {
            if ($scope instanceof ApiScope) {
                $scopes[] = $scope;
            }
        }

        $expires = $form->get('ablauf')->getData();
        $issued = $this->service->issue(
            (string) $form->get('name')->getData(),
            $scopes,
            // Bis zum Ende des gewählten Tages: Wer den 31. wählt, meint ihn mit.
            $expires instanceof \DateTimeImmutable ? $expires->setTime(23, 59, 59) : null,
            $this->currentUser(),
        );

        $this->addFlash('success', 'api.token.issued');

        return $issued->secret;
    }
}
