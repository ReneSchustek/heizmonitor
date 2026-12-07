<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Fragt vor einer Handlung, die den Schutz eines Kontos verringert, erneut nach dem Kennwort.
 *
 * Eine angemeldete Sitzung allein beweist nicht, dass der Kontoinhaber davorsitzt.
 */
final readonly class PasswordConfirmation
{
    public function __construct(
        private UserPasswordHasherInterface $hasher,
        #[Autowire(service: 'limiter.password_confirmation_per_account')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    /**
     * @return ?string Übersetzungsschlüssel der Ablehnung, oder `null`, wenn das Kennwort stimmt
     */
    public function refusalFor(User $user, #[\SensitiveParameter] string $password): ?string
    {
        // Gehasht, damit im Zwischenspeicher keine Adressen stehen.
        $attempts = $this->limiter->create(hash('sha256', $user->getUserIdentifier()));

        if (!$attempts->consume()->isAccepted()) {
            return 'two_factor.confirm.throttled';
        }

        if (!$this->hasher->isPasswordValid($user, $password)) {
            return 'two_factor.confirm.wrong';
        }

        $attempts->reset();

        return null;
    }
}
