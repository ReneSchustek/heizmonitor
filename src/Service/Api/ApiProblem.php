<?php

declare(strict_types=1);

namespace App\Service\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die eine Form, in der die Schnittstelle einen Fehler meldet.
 *
 * Immer dasselbe Schema. Ein Aufrufer, der drei Formen unterscheiden muss, wertet die
 * dritte nicht mehr aus — und übersieht damit genau den Fehler, den er behandeln sollte.
 *
 * Kein interner Pfad, keine Ablaufspur, kein Klassenname. Eine Fehlermeldung geht nach
 * außen; sie darf sagen, was der Aufrufer falsch gemacht hat, und sonst nichts. Was zur
 * Fehlersuche gebraucht wird, steht im Protokoll der Anwendung.
 *
 * Der Schlüssel ist maschinenlesbar und stabil, der Text erklärt ihn für Menschen.
 */
final readonly class ApiProblem
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Ohne Platzhalter. Ein Fehlertext, der Werte aus der Anfrage einsetzt, ist die
     * Stelle, an der ein interner Name doch noch nach außen gerät.
     */
    public function response(int $status, string $code): JsonResponse
    {
        return new JsonResponse([
            'error' => [
                'code' => $code,
                'message' => $this->translator->trans('api.error.'.$code),
            ],
        ], $status);
    }
}
