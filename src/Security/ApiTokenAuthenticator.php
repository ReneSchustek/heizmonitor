<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\ApiToken;
use App\Service\Api\ApiProblem;
use App\Service\ApiTokens;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Die Anmeldung an der Schnittstelle: ein Token im Kopf `Authorization`.
 *
 * Das Token ist der Benutzer. Damit hängen die Befugnisse am Token und nicht am Konto,
 * das es ausgegeben hat: Ein Verwalter, der ein Lesetoken ausgibt, gibt kein Verwalterrecht
 * mit.
 *
 * Ein widerrufenes Token wird sofort abgewiesen. Es gibt keine Sitzung, in der ein
 * einmal geprüfter Zugang weiterlebte — jeder Aufruf prüft neu.
 *
 * Die Fehlermeldung unterscheidet nicht zwischen „unbekannt", „abgelaufen" und
 * „widerrufen". Wer probiert, soll aus der Antwort nicht lernen, dass ein Schlüssel einmal
 * gültig war.
 *
 * Die Begrenzung zählt je Token und nicht je Adresse. Hinter einer Adresse kann ein
 * ganzer Haushalt sitzen; hinter einem Token sitzt genau ein Programm.
 */
final class ApiTokenAuthenticator extends AbstractAuthenticator
{
    private const string HEADER = 'Authorization';
    private const string SCHEME = 'Bearer ';

    public function __construct(
        private readonly ApiTokens $tokens,
        private readonly ApiProblem $problem,
        #[Autowire(service: 'limiter.api_per_token')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $secret = $this->secretOf($request);

        if (null === $secret) {
            throw new CustomUserMessageAuthenticationException('missing_token');
        }

        $token = $this->tokens->verify($secret);

        if (!$token instanceof ApiToken) {
            throw new CustomUserMessageAuthenticationException('invalid_token');
        }

        // Gezählt wird erst nach der Prüfung: Die Kennung des Tokens ist der Schlüssel des
        // Zählers, ein unbekanntes Token hat keine.
        if (!$this->limiter->create((string) $token->getId())->consume()->isAccepted()) {
            throw new CustomUserMessageAuthenticationException('rate_limited');
        }

        $this->tokens->touch($token);

        // Der Träger bringt das Token selbst mit: Ein Nachladen über den Benutzerspeicher
        // wäre eine zweite Abfrage nach derselben Zeile.
        return new SelfValidatingPassport(new UserBadge($token->getUserIdentifier(), static fn (): ApiToken => $token));
    }

    public function onAuthenticationSuccess(Request $request, mixed $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $code = $exception instanceof CustomUserMessageAuthenticationException ? $exception->getMessageKey() : 'invalid_token';

        return $this->problem->response('rate_limited' === $code ? Response::HTTP_TOO_MANY_REQUESTS : Response::HTTP_UNAUTHORIZED, $code);
    }

    /**
     * Der Schlüssel aus dem Kopf — oder nichts.
     */
    private function secretOf(Request $request): ?string
    {
        $header = $request->headers->get(self::HEADER);

        if (!\is_string($header) || !str_starts_with($header, self::SCHEME)) {
            return null;
        }

        $secret = trim(substr($header, \strlen(self::SCHEME)));

        return '' === $secret ? null : $secret;
    }
}
