<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use App\Service\AccountRemoval;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Löscht ein Konto endgültig. Wer es nur aussperren will, nimmt `app:user:disable`.
 */
#[AsCommand(name: 'app:user:delete', description: 'Löscht ein Konto endgültig.')]
final class UserDeleteCommand
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AccountRemoval $removal,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'E-Mail-Adresse des Kontos')]
        string $email,
        #[Option(description: 'Ohne Rückfrage löschen')]
        bool $force = false,
    ): int {
        $user = $this->users->findOneByEmail($email);

        if (null === $user) {
            $io->error($this->translator->trans('console.user.unknown_account', ['%email%' => $email]));

            return Command::FAILURE;
        }

        $refusal = $this->removal->refusalFor($user);

        if (null !== $refusal) {
            $io->error($this->translator->trans($refusal, ['%email%' => $user->getEmail()]));

            return Command::FAILURE;
        }

        if (!$force && !$io->confirm($this->translator->trans('console.user_delete.confirm', ['%email%' => $user->getEmail()]), false)) {
            $io->warning($this->translator->trans('console.user_delete.aborted'));

            return Command::FAILURE;
        }

        $id = $user->getId();
        $address = $user->getEmail();
        $this->removal->remove($user);

        // Nur die Kennung: Die Adresse soll nach dem Löschen nirgends neu entstehen.
        $this->logger->notice('Konto {id} über die Konsole gelöscht.', ['id' => $id]);

        $io->success($this->translator->trans('console.user_delete.done', ['%email%' => $address]));

        return Command::SUCCESS;
    }
}
