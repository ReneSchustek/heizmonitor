<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Repository\UserRepository;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Hält fest, wann sich ein Konto zuletzt angemeldet hat.
 *
 * Der Wert ist kein Beiwerk: Wer wissen will, ob ein Konto noch gebraucht wird oder ob
 * sich jemand Fremdes angemeldet hat, liest genau hier nach.
 */
#[AsEventListener]
final readonly class LoginSuccessListener
{
    public function __construct(
        private UserRepository $users,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        // Nach dem Kennwort allein ist noch niemand angemeldet; vermerkt wird erst nach dem
        // zweiten Faktor.
        if (!$user instanceof User || $event->getAuthenticatedToken() instanceof TwoFactorTokenInterface) {
            return;
        }

        $user->setLastLoginAt($this->clock->now());
        $this->users->save($user);
    }
}
