<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Prüft den Zustand eines Kontos — und zwar erst, nachdem das Kennwort geprüft wurde.
 *
 * `checkPreAuth` bleibt leer. Würde die Sperre dort greifen, antwortete die
 * Anwendung für ein gesperrtes Konto messbar früher als für ein gültiges: Der teure
 * Kennwort-Hash liefe gar nicht erst. Wer die Antwortzeiten misst, könnte damit
 * herausfinden, welche Adressen es gibt.
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if (!$user instanceof User || $user->isActive()) {
            return;
        }

        throw new CustomUserMessageAccountStatusException('security.account_disabled');
    }
}
