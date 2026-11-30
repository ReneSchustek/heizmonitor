<?php

declare(strict_types=1);

namespace App\Port\Exception;

/**
 * Die Anmeldung an der Gegenstelle ist gescheitert.
 *
 * Nicht wiederholbar. Ein falsches Kennwort wird beim zweiten Versuch nicht richtig,
 * und viele Gegenstellen sperren nach einigen Fehlversuchen das Konto — ein Wiederholen
 * verwandelte einen Konfigurationsfehler in einen Ausfall.
 */
final class AuthenticationFailedException extends IntegrationException
{
    public function isRetryable(): bool
    {
        return false;
    }
}
