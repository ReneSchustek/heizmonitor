<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\AbstractRequestRateLimiter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Begrenzt Anmeldeversuche getrennt nach Konto und nach Absenderadresse.
 *
 * Symfony zählt von sich aus je Kombination aus Benutzername und Absenderadresse. Das
 * hält einen Angreifer nicht auf, der dasselbe Konto von vielen Adressen aus versucht —
 * jede Adresse hätte ihren eigenen frischen Zähler. Deshalb zählt hier ein Zähler nur das
 * Konto und ein zweiter, großzügigerer, nur die Adresse.
 *
 * Die Schlüssel werden mit dem Anwendungsgeheimnis gehasht: Im Zwischenspeicher stünde
 * sonst eine Liste der Adressen, unter denen sich jemand anzumelden versucht hat.
 */
final class LoginRateLimiter extends AbstractRequestRateLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.login_per_account')]
        private readonly RateLimiterFactoryInterface $accountLimiter,
        #[Autowire(service: 'limiter.login_per_address')]
        private readonly RateLimiterFactoryInterface $addressLimiter,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private readonly string $secret,
    ) {
    }

    protected function getLimiters(Request $request): array
    {
        $account = (string) $request->attributes->get(SecurityRequestAttributes::LAST_USERNAME, '');

        return [
            $this->accountLimiter->create($this->hash(mb_strtolower(trim($account)))),
            $this->addressLimiter->create($this->hash((string) $request->getClientIp())),
        ];
    }

    private function hash(string $value): string
    {
        // Die zwölf Zeichen sind ein Richtwert, nicht gemessen.
        return strtr(substr(base64_encode(hash_hmac('sha256', $value, $this->secret, true)), 0, 12), '/+', '._');
    }
}
