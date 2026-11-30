<?php

declare(strict_types=1);

namespace App\EventListener;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Twig\Environment;

/**
 * Was geschieht, wenn eine Anmeldung scheitert.
 *
 * Zwei Dinge: Der Versuch wird festgehalten, und zu viele Versuche bekommen eine eigene
 * Antwort.
 *
 * Protokolliert wird der Versuch, nicht die Eingabe. Kein Kennwort, keine
 * Sitzungskennung — ein Protokoll, das Kennwörter enthält, ist ein zweiter Ort, an dem sie
 * stehen.
 *
 * Bei zu vielen Versuchen antwortet die Anwendung mit 429. Ohne das führte die Sperre
 * zu einer gewöhnlichen Weiterleitung mit Fehlermeldung, und von außen wäre sie von einem
 * falschen Kennwort nicht zu unterscheiden — auch nicht für einen Überwachungsdienst, der
 * einen laufenden Angriff bemerken soll.
 */
#[AsEventListener]
#[WithMonologChannel('app')]
final readonly class LoginFailureListener
{
    public function __construct(
        private LoggerInterface $logger,
        private Environment $twig,
    ) {
    }

    public function __invoke(LoginFailureEvent $event): void
    {
        $request = $event->getRequest();
        $attemptedAccount = (string) $request->attributes->get(SecurityRequestAttributes::LAST_USERNAME, '');
        $throttled = $event->getException() instanceof TooManyLoginAttemptsAuthenticationException;

        $this->logger->warning('Anmeldung fehlgeschlagen.', [
            'account' => $attemptedAccount,
            'address' => $request->getClientIp(),
            'throttled' => $throttled,
        ]);

        if (!$throttled) {
            return;
        }

        $event->setResponse(new Response(
            $this->twig->render('security/login.html.twig', [
                'error' => $event->getException(),
                'last_username' => $attemptedAccount,
            ]),
            Response::HTTP_TOO_MANY_REQUESTS,
        ));
    }
}
