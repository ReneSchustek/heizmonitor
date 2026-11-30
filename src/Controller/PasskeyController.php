<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Passkey;
use App\Entity\User;
use App\Repository\PasskeyRepository;
use App\Security\Voter\PasskeyVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Die Verwaltung der eingetragenen Passkeys.
 *
 * Das Eintragen selbst steht nicht hier: Es läuft über die Steuerungen des Bundles
 * (`config/services.yaml`), weil dabei der Browser mit dem Gerät verhandelt und die
 * Anwendung nur die Bedingungen stellt und die Antwort prüft.
 */
#[Route('/profil/zweiter-faktor/passkey')]
final class PasskeyController extends AbstractController
{
    use ChecksFormToken;

    /** So lang wie der Anzeigename eines Kontos — mehr trägt die Spalte nicht. */
    private const int MAXIMUM_NAME_LENGTH = 120;

    public function __construct(
        private readonly PasskeyRepository $passkeys,
    ) {
    }

    #[Route('/{id}/umbenennen', name: 'passkey_rename', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function rename(Request $request, Passkey $passkey): Response
    {
        $this->denyAccessUnlessGranted(PasskeyVoter::MANAGE, $passkey);
        $this->assertCsrfToken($request, 'passkey_rename');

        $name = trim($request->request->getString('name'));

        if ('' === $name) {
            $this->addFlash('error', 'passkey.name_missing');

            return $this->backToTab();
        }

        $passkey->setName(mb_substr($name, 0, self::MAXIMUM_NAME_LENGTH));
        $this->passkeys->store($passkey);

        $this->addFlash('success', 'passkey.renamed');

        return $this->backToTab();
    }

    #[Route('/{id}/entfernen', name: 'passkey_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, Passkey $passkey): Response
    {
        $this->denyAccessUnlessGranted(PasskeyVoter::MANAGE, $passkey);
        $this->assertCsrfToken($request, 'passkey_remove');

        if ($this->isLastWayIn($passkey->getUser())) {
            $this->addFlash('error', 'passkey.last_way_in');

            return $this->backToTab();
        }

        $this->passkeys->remove($passkey);
        $this->addFlash('success', 'passkey.removed');

        return $this->backToTab();
    }

    /**
     * Zurück auf den Reiter der Passkeys — sonst stünde nach jedem Umbenennen wieder der
     * Zeitcode offen.
     */
    private function backToTab(): Response
    {
        return $this->redirect($this->generateUrl('two_factor').'#passkeys');
    }

    /**
     * Ob dieses Konto nach dem Entfernen ohne Anmeldeweg dastünde.
     *
     * Im Regelfall bleibt das Kennwort, und dann ist die Frage schnell beantwortet. Ein
     * Konto ohne Kennwort ist trotzdem kein gedachter Fall: Es entsteht, sobald jemand ein
     * Konto anlegt und ihm nur einen Passkey gibt. Wer dessen letzten Schlüssel entfernte,
     * hätte niemanden mehr, der hineinkäme — auch keinen Verwalter.
     */
    private function isLastWayIn(User $owner): bool
    {
        return '' === $owner->getPassword() && $this->passkeys->countOwnedBy($owner) <= 1;
    }
}
