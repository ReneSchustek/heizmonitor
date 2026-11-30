<?php

declare(strict_types=1);

namespace App\Port\Exception;

/**
 * Die Gegenstelle hat nicht rechtzeitig geantwortet.
 *
 * Wiederholbar, aber mit wachsendem Abstand: Wer sofort nachlegt, verdoppelt die Last auf
 * einer Gegenstelle, die ohnehin schon zu langsam war.
 */
final class TimeoutException extends IntegrationException
{
    public function isRetryable(): bool
    {
        return true;
    }
}
