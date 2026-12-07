<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\TwoFactorSetupType;
use App\Repository\PasskeyRepository;
use App\Security\PasswordConfirmation;
use App\Security\TwoFactor\BackupCodeManager;
use App\Security\TwoFactor\TwoFactorPersister;
use App\Service\QrCodeRenderer;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Der zweite Faktor des eigenen Kontos.
 *
 * Bewusst ohne Kennung im Pfad: Ein Verwalter darf ein fremdes Profil bearbeiten, aber
 * niemals dessen zweiten Faktor. Wer das könnte, könnte den Schutz eines fremden Kontos
 * abschalten — und säße damit hinter dem Kennwort allein.
 */
#[Route('/profil/zweiter-faktor')]
final class TwoFactorController extends AbstractController
{
    use ChecksFormToken;
    use KnowsTheUser;

    private const string PENDING_SECRET = 'two_factor.pending_secret';
    private const string FRESH_BACKUP_CODES = 'two_factor.fresh_backup_codes';

    #[Route('', name: 'two_factor', methods: ['GET'])]
    public function overview(Request $request, PasskeyRepository $passkeys): Response
    {
        $user = $this->currentUser();

        return $this->render('two_factor/overview.html.twig', [
            'subject' => $user,
            'passkeys' => $passkeys->findOwnedBy($user),
            'fresh_backup_codes' => $this->takeFreshBackupCodes($request->getSession()),
        ]);
    }

    #[Route('/einrichten', name: 'two_factor_setup', methods: ['GET', 'POST'])]
    public function setup(
        Request $request,
        TotpAuthenticatorInterface $authenticator,
        BackupCodeManager $backupCodes,
        TwoFactorPersister $persister,
        QrCodeRenderer $qrCodes,
        TranslatorInterface $translator,
    ): Response {
        $user = $this->currentUser();

        if ($user->isTotpAuthenticationEnabled()) {
            return $this->backToTab('zeitcode');
        }

        $session = $request->getSession();
        $secret = $this->pendingSecret($session, $authenticator);

        // Der Klartext hängt vorerst nur am geladenen Konto. In die Datenbank kommt er
        // erst, wenn ein gültiger Code belegt, dass die App ihn übernommen hat — sonst
        // sperrte eine abgebrochene Einrichtung das Konto aus.
        $user->setTotpSecret($secret);

        $form = $this->createForm(TwoFactorSetupType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $code = (string) $form->get('code')->getData();

            if ($authenticator->checkCode($user, $code)) {
                $persister->persist($user);
                $session->remove(self::PENDING_SECRET);
                $session->set(self::FRESH_BACKUP_CODES, $backupCodes->generate($user));
                $this->addFlash('success', 'two_factor.totp.enabled');

                return $this->redirectToRoute('two_factor');
            }

            $form->get('code')->addError(new FormError($translator->trans('two_factor.totp.wrong_code')));
        }

        return $this->render('two_factor/setup.html.twig', [
            'form' => $form,
            'qr_code' => $qrCodes->render($authenticator->getQRContent($user)),
            'secret' => $secret,
        ]);
    }

    #[Route('/abschalten', name: 'two_factor_disable', methods: ['POST'])]
    public function disable(Request $request, TwoFactorPersister $persister, PasswordConfirmation $confirmation): Response
    {
        $this->assertCsrfToken($request, 'two_factor_disable');

        $user = $this->currentUser();

        if (!$this->isConfirmed($request, $confirmation, $user)) {
            return $this->backToTab('zeitcode');
        }

        $user->disableTotpAuthentication();
        $this->dropBackupCodesWithoutFactor($user);
        $persister->persist($user);

        $this->addFlash('success', 'two_factor.totp.disabled');

        return $this->backToTab('zeitcode');
    }

    #[Route('/e-mail', name: 'two_factor_email', methods: ['POST'])]
    public function toggleEmail(Request $request, TwoFactorPersister $persister, PasswordConfirmation $confirmation): Response
    {
        $this->assertCsrfToken($request, 'two_factor_email');

        $user = $this->currentUser();
        $enabled = !$user->isEmailAuthEnabled();

        // Einschalten erhöht den Schutz und braucht keine Rückfrage.
        if (!$enabled && !$this->isConfirmed($request, $confirmation, $user)) {
            return $this->backToTab('nachricht');
        }

        $user->setEmailAuthEnabled($enabled);
        $this->dropBackupCodesWithoutFactor($user);
        $persister->persist($user);

        $this->addFlash('success', $enabled ? 'two_factor.email.enabled' : 'two_factor.email.disabled');

        return $this->backToTab('nachricht');
    }

    #[Route('/ersatzcodes', name: 'two_factor_backup_codes', methods: ['POST'])]
    public function renewBackupCodes(Request $request, BackupCodeManager $backupCodes, PasswordConfirmation $confirmation): Response
    {
        $this->assertCsrfToken($request, 'two_factor_backup_codes');

        $user = $this->currentUser();

        // Ohne zweiten Faktor gibt es nichts zu ersetzen. Codes auf Vorrat wären ein
        // Anmeldeweg, der neben dem Kennwort herliefe, statt es zu ergänzen.
        if (!$this->hasSecondFactor($user)) {
            $this->addFlash('error', 'two_factor.backup_codes.needs_factor');

            return $this->backToTab('ersatzcodes');
        }

        if (!$this->isConfirmed($request, $confirmation, $user)) {
            return $this->backToTab('ersatzcodes');
        }

        $request->getSession()->set(self::FRESH_BACKUP_CODES, $backupCodes->generate($user));
        $this->addFlash('success', 'two_factor.backup_codes.renewed');

        // Ohne Sprungmarke: Die frischen Codes stehen über den Reitern und werden genau
        // einmal angezeigt. Ein Sprung auf den Reiter scrollte an ihnen vorbei.
        return $this->redirectToRoute('two_factor');
    }

    private function isConfirmed(Request $request, PasswordConfirmation $confirmation, User $user): bool
    {
        $refusal = $confirmation->refusalFor($user, $request->request->getString('password'));

        if (null === $refusal) {
            return true;
        }

        $this->addFlash('error', $refusal);

        return false;
    }

    /**
     * Zurück auf den Reiter, von dem die Handlung ausging.
     *
     * Ohne Sprungmarke stünde nach jedem Abschicken wieder der erste Reiter offen — und
     * wer die E-Mail-Anmeldung eingeschaltet hat, sähe den Zeitcode.
     */
    private function backToTab(string $anchor): Response
    {
        return $this->redirect($this->generateUrl('two_factor').'#'.$anchor);
    }

    private function pendingSecret(SessionInterface $session, TotpAuthenticatorInterface $authenticator): string
    {
        $secret = $session->get(self::PENDING_SECRET);

        if (\is_string($secret) && '' !== $secret) {
            return $secret;
        }

        $secret = $authenticator->generateSecret();
        $session->set(self::PENDING_SECRET, $secret);

        return $secret;
    }

    /**
     * Die Codes werden genau einmal angezeigt. Danach sind sie nirgends mehr lesbar — in
     * der Datenbank steht nur ihr Hash.
     *
     * @return list<string>
     */
    private function takeFreshBackupCodes(SessionInterface $session): array
    {
        $codes = $session->remove(self::FRESH_BACKUP_CODES);

        if (!\is_array($codes)) {
            return [];
        }

        return array_values(array_filter($codes, static fn (mixed $code): bool => \is_string($code)));
    }

    private function dropBackupCodesWithoutFactor(User $user): void
    {
        if ($this->hasSecondFactor($user)) {
            return;
        }

        $user->setBackupCodes([]);
    }

    private function hasSecondFactor(User $user): bool
    {
        return $user->isTotpAuthenticationEnabled() || $user->isEmailAuthEnabled();
    }
}
