<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use App\Security\TwoFactor\TwoFactorPersister;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Der Weg zurück, wenn das Telefon weg ist und die Ersatzcodes mit ihm.
 *
 * Eine Anwendung mit zweitem Faktor und ohne diesen Befehl ist eine Falle: Wer sich
 * aussperrt, kommt nur noch über die Datenbank hinein — und wer das kann, braucht keine
 * Anmeldung mehr.
 */
#[AsCommand(name: 'app:user:2fa:disable', description: 'Schaltet den zweiten Faktor eines Kontos ab.')]
final class UserTwoFactorDisableCommand
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TwoFactorPersister $persister,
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

        $user->disableTotpAuthentication();
        $user->setEmailAuthEnabled(false);
        $user->setBackupCodes([]);
        $this->persister->persist($user);

        $this->logger->notice('Zweiter Faktor von Konto {account} über die Konsole abgeschaltet.', [
            'account' => $user->getUserIdentifier(),
        ]);

        $io->success($this->translator->trans('console.user_2fa.done', ['%email%' => $user->getEmail()]));
        $io->note($this->translator->trans('console.user_2fa.note'));

        return Command::SUCCESS;
    }
}
