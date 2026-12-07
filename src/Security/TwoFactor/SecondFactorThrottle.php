<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Begrenzt die Versuche am zweiten Faktor mit einem eigenen Zähler.
 *
 * Die Begrenzung der Anmeldung reicht hier nicht: Sie beginnt nach jedem richtigen Kennwort
 * von vorn. Wer das Kennwort kennt, bekäme damit beliebig viele Versuche am Code. Diesen
 * Zähler leert deshalb nur ein richtiger zweiter Faktor.
 */
final readonly class SecondFactorThrottle
{
    public function __construct(
        #[Autowire(service: 'limiter.second_factor_per_account')]
        private RateLimiterFactoryInterface $limiter,
        private ClockInterface $clock,
    ) {
    }

    #[AsEventListener(event: TwoFactorAuthenticationEvents::ATTEMPT)]
    public function countAttempt(TwoFactorAuthenticationEvent $event): void
    {
        $limit = $this->limiterFor($event)->consume();

        if ($limit->isAccepted()) {
            return;
        }

        $seconds = $limit->getRetryAfter()->getTimestamp() - $this->clock->now()->getTimestamp();

        throw new TooManyLoginAttemptsAuthenticationException((int) ceil($seconds / 60));
    }

    #[AsEventListener(event: TwoFactorAuthenticationEvents::SUCCESS)]
    public function forgetAttempts(TwoFactorAuthenticationEvent $event): void
    {
        $this->limiterFor($event)->reset();
    }

    private function limiterFor(TwoFactorAuthenticationEvent $event): LimiterInterface
    {
        // Gehasht, damit im Zwischenspeicher keine Adressen stehen.
        return $this->limiter->create(hash('sha256', $event->getToken()->getUserIdentifier()));
    }
}
