<?php

declare(strict_types=1);

namespace App\Port\Exception;

/**
 * Die Antwort kam an, war aber nicht zu gebrauchen — anderes Format, fehlendes Feld,
 * geänderte Schnittstelle.
 *
 * Nicht wiederholbar. Dieselbe Anfrage bekommt dieselbe Antwort; hier hilft kein
 * zweiter Versuch, sondern eine Anpassung.
 */
final class UnexpectedResponseException extends IntegrationException
{
    public function isRetryable(): bool
    {
        return false;
    }
}
