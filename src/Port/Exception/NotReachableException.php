<?php

declare(strict_types=1);

namespace App\Port\Exception;

/**
 * Die Gegenstelle war nicht zu erreichen — Netz weg, Gerät aus, Name unbekannt.
 *
 * Wiederholbar: Ein Netz, das gerade nicht da war, ist gleich vielleicht wieder da.
 */
final class NotReachableException extends IntegrationException
{
    public function isRetryable(): bool
    {
        return true;
    }
}
