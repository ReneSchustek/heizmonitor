<?php

declare(strict_types=1);

namespace App\Command;

use App\Form\ChangePasswordType;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Setzt das Kennwort eines Kontos neu — der Weg zurück, wenn es vergessen ist.
 *
 * Die Anwendung verschickt keinen Verweis zum Zurücksetzen: Ohne eingerichteten Mailversand
 * gäbe es ihn nicht, und mit ihm wäre das Postfach der zweite Schlüssel zum Konto. Wer auf
 * die Konsole kommt, hat ohnehin Zugriff auf die Datenbank.
 *
 * Das Kennwort ist nie ein Argument. Es landete sonst in der Shell-Historie und in der
 * Prozessliste. Es wird verdeckt abgefragt und lässt sich trotzdem über eine Leitung
 * hereinreichen.
 */
#[AsCommand(name: 'app:user:password', description: 'Setzt das Kennwort eines Kontos neu.')]
final class UserPasswordCommand
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'E-Mail-Adresse des Kontos')]
        string $email,
    ): int {
        $user = $this->users->findOneByEmail($email);

        if (null === $user) {
            $io->error($this->translator->trans('console.user.unknown_account', ['%email%' => $email]));

            return Command::FAILURE;
        }

        $password = $io->askHidden($this->translator->trans('console.user_password.ask'));

        if (!\is_string($password) || mb_strlen($password) < ChangePasswordType::MINIMUM_LENGTH) {
            $io->error($this->translator->trans('console.user_create.password_short', [
                '%count%' => ChangePasswordType::MINIMUM_LENGTH,
            ]));

            return Command::INVALID;
        }

        if ($io->askHidden($this->translator->trans('console.user_password.repeat')) !== $password) {
            $io->error($this->translator->trans('console.user_password.mismatch'));

            return Command::INVALID;
        }

        // Mit dem Hash ändert sich, was jede bestehende Sitzung über das Konto weiß. Symfony
        // vergleicht beim nächsten Aufruf beides und meldet die Sitzung dann ab.
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->users->save($user);

        $this->logger->notice('Kennwort von Konto {account} über die Konsole neu gesetzt.', [
            'account' => $user->getUserIdentifier(),
        ]);

        $io->success($this->translator->trans('console.user_password.done', ['%email%' => $user->getEmail()]));

        if (!$user->isActive()) {
            // Ein neues Kennwort ist keine Freigabe. Wer gesperrt wurde, bleibt es, bis das
            // jemand ausdrücklich zurücknimmt.
            $io->note($this->translator->trans('console.user_password.still_locked', ['%email%' => $user->getEmail()]));
        }

        return Command::SUCCESS;
    }
}
