<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Service\Api\ApiProblem;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Übersetzt jeden Fehler der Schnittstelle in dieselbe Form.
 *
 * Ohne diesen Zuhörer bekäme ein Aufrufer eine HTML-Fehlerseite — und im schlimmsten Fall
 * eine mit Ablaufspur, Klassennamen und Pfaden darin. Eine Fehlermeldung geht nach außen; sie
 * darf sagen, was der Aufrufer falsch gemacht hat, und sonst nichts.
 *
 * Der Grund bleibt im Protokoll der Anwendung. Er verschwindet nicht: Symfony
 * protokolliert die Ausnahme wie sonst auch, sie steht nur nicht in der Antwort.
 */
// Priorität -1: Die Antwort beendet die Behandlung, das Protokollieren (Priorität 0) muss
// vorher gelaufen sein.
#[AsEventListener(event: ExceptionEvent::class, priority: -1)]
final readonly class ApiExceptionListener
{
    public function __construct(
        private ApiProblem $problem,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;

        $event->setResponse($this->problem->response($status, $this->codeFor($status)));
    }

    /**
     * Der Schlüssel zum Zustand — eine geschlossene Liste.
     *
     * Was hier nicht steht, ist ein Fehler der Anwendung und heißt nach außen genau das:
     * `internal_error`. Der Klassenname der Ausnahme wäre eine Auskunft über den Aufbau der
     * Anwendung, die niemand von außen braucht.
     */
    private function codeFor(int $status): string
    {
        return match ($status) {
            Response::HTTP_BAD_REQUEST => 'malformed_body',
            Response::HTTP_UNAUTHORIZED => 'invalid_token',
            Response::HTTP_FORBIDDEN => 'forbidden',
            Response::HTTP_NOT_FOUND => 'not_found',
            Response::HTTP_METHOD_NOT_ALLOWED => 'method_not_allowed',
            default => 'internal_error',
        };
    }
}
