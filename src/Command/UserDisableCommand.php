<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sperrt ein Konto oder gibt es wieder frei.
 *
 * Gesperrt statt gelöscht. Ein gelöschtes Konto nähme seine Spur im Änderungsprotokoll
 * mit; ein gesperrtes kommt nicht mehr hinein und bleibt trotzdem als Urheber lesbar.
 */
#[AsCommand(name: 'app:user:disable', description: 'Sperrt ein Konto oder gibt es wieder frei.')]
final class UserDisableCommand
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'E-Mail-Adresse des Kontos')]
        string $email,
        #[Option(description: 'Statt zu sperren wieder freigeben')]
        bool $enable = false,
    ): int {
        $user = $this->users->findOneByEmail($email);

        if (null === $user) {
            $io->error($this->translator->trans('console.user.unknown_account', ['%email%' => $email]));

            return Command::FAILURE;
        }

        $user->setActive($enable);
        $this->users->save($user);

        $this->logger->notice('Konto {account} über die Konsole {change}.', [
            'account' => $user->getUserIdentifier(),
            'change' => $enable ? 'freigegeben' : 'gesperrt',
        ]);

        $io->success($this->translator->trans(
            $enable ? 'console.user_disable.released' : 'console.user_disable.locked',
            ['%email%' => $user->getEmail()],
        ));

        return Command::SUCCESS;
    }
}
