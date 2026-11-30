<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendTwoFactorAuthCode;
use App\Repository\UserRepository;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Verschickt den Anmeldecode per E-Mail.
 *
 * Aus der Warteschlange und nicht aus der Anfrage. Ein hängender Mailserver ließe sonst
 * die Anmeldeseite hängen — und aus der Wartezeit wäre abzulesen, ob es das Konto gibt.
 */
#[AsMessageHandler]
final readonly class SendTwoFactorAuthCodeHandler
{
    public function __construct(
        private UserRepository $users,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        #[Autowire('%env(MAILER_FROM)%')]
        private string $senderAddress,
    ) {
    }

    /**
     * Liest den Code beim Versand frisch aus dem Konto. Ein wiederholter Versuch schickt
     * damit denselben Code wie der erste — und einen abgelösten nie hinterher.
     */
    public function __invoke(SendTwoFactorAuthCode $message): void
    {
        $user = $this->users->find($message->userId);

        // Konto entfernt oder Verfahren abgeschaltet, seit der Auftrag in der Schlange steht:
        // Es gibt nichts mehr zu schicken.
        if (null === $user || !$user->isEmailAuthEnabled()) {
            return;
        }

        $code = $user->getEmailAuthCode();

        // Ist der Code im Konto schon gelöscht, wird keiner nachgeschickt.
        if (null === $code) {
            return;
        }

        $this->mailer->send(
            (new TemplatedEmail())
                ->from(new Address($this->senderAddress, $this->translator->trans('app.name')))
                ->to($user->getEmailAuthRecipient())
                ->subject($this->translator->trans('two_factor.mail.subject'))
                ->textTemplate('mail/two_factor_code.txt.twig')
                ->context([
                    'code' => $code,
                    'name' => $user->getDisplayName(),
                ]),
        );
    }
}
