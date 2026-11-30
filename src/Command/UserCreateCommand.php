<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Enum\UserRole;
use App\Form\ChangePasswordType;
use App\Repository\UserRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Legt ein Konto an — der einzige Weg zum ersten Konto einer Installation.
 *
 * Die Anwendung bietet dafür keine Seite an: Ein offener Einrichtungsassistent im
 * Netz gehört dem, der die Adresse zuerst aufruft.
 */
#[AsCommand(name: 'app:user:create', description: 'Legt ein Benutzerkonto an.')]
final class UserCreateCommand
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ClockInterface $clock,
        private readonly ValidatorInterface $validator,
        #[Autowire('%kernel.default_locale%')]
        private readonly string $defaultLocale,
        #[Autowire('%app.display_timezone%')]
        private readonly string $defaultTimezone,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'E-Mail-Adresse, zugleich der Anmeldename')]
        string $email,
        #[Argument(description: 'Anzeigename')]
        string $displayName,
        #[Option(description: 'Rolle des Kontos: admin oder viewer')]
        string $role = 'admin',
    ): int {
        $chosenRole = UserRole::tryFrom($role);

        if (null === $chosenRole) {
            $io->error($this->translator->trans('console.user.unknown_role', [
                '%role%' => $role,
                '%roles%' => implode(', ', UserRole::names()),
            ]));

            return Command::INVALID;
        }

        if (!$this->isValidEmail($email)) {
            $io->error($this->translator->trans('console.user_create.bad_email', ['%email%' => $email]));

            return Command::INVALID;
        }

        if (null !== $this->users->findOneByEmail($email)) {
            $io->error($this->translator->trans('console.user_create.exists', ['%email%' => User::normalizeEmail($email)]));

            return Command::FAILURE;
        }

        $password = $io->askHidden('Kennwort (Eingabe bleibt unsichtbar)');

        if (!\is_string($password) || mb_strlen($password) < ChangePasswordType::MINIMUM_LENGTH) {
            $io->error($this->translator->trans('console.user_create.password_short', [
                '%count%' => ChangePasswordType::MINIMUM_LENGTH,
            ]));

            return Command::INVALID;
        }

        $user = new User($email, $displayName, $this->defaultLocale, $this->defaultTimezone, $this->clock->now());
        $user->setRoles([$chosenRole->role()]);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        $this->users->save($user);

        $io->success($this->translator->trans('console.user_create.done', [
            '%email%' => $user->getEmail(),
            '%role%' => $chosenRole->value,
        ]));

        return Command::SUCCESS;
    }

    private function isValidEmail(string $email): bool
    {
        return 0 === \count($this->validator->validate($email, new Email()));
    }
}
