<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\UserRole;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Setzt die Rolle eines Kontos.
 *
 * Über die Konsole und nicht über die Oberfläche. Wer Rollen vergeben darf, sitzt am
 * Rechner; eine Schaltfläche dafür wäre der Weg, auf dem sich ein übernommenes Konto selbst
 * zum Verwalter macht.
 */
#[AsCommand(name: 'app:user:promote', description: 'Setzt die Rolle eines Kontos.')]
final class UserPromoteCommand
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
        #[Argument(description: 'Neue Rolle: admin oder viewer')]
        string $role,
    ): int {
        $chosenRole = UserRole::tryFrom($role);

        if (null === $chosenRole) {
            $io->error($this->translator->trans('console.user.unknown_role', [
                '%role%' => $role,
                '%roles%' => implode(', ', UserRole::names()),
            ]));

            return Command::INVALID;
        }

        $user = $this->users->findOneByEmail($email);

        if (null === $user) {
            $io->error($this->translator->trans('console.user.unknown_account', ['%email%' => $email]));

            return Command::FAILURE;
        }

        // Die Rolle wird gesetzt, nicht ergänzt: Zwei Rollen gleichzeitig gäbe es sonst
        // still, und welche gilt, wüsste niemand mehr.
        $user->setRoles([$chosenRole->role()]);
        $this->users->save($user);

        $this->logger->notice('Rolle von Konto {account} über die Konsole auf {role} gesetzt.', [
            'account' => $user->getUserIdentifier(),
            'role' => $chosenRole->value,
        ]);

        $io->success($this->translator->trans('console.user_promote.done', [
            '%email%' => $user->getEmail(),
            '%role%' => $chosenRole->value,
        ]));

        return Command::SUCCESS;
    }
}
